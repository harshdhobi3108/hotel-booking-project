<?php

declare(strict_types=1);

/**
 * =========================================================
 * HOTEL LUX - AI CLIENT
 * =========================================================
 *
 * Central orchestration layer for HotelLux AI.
 *
 * Supports:
 * - Guest AI requests
 * - Authenticated customer AI requests
 * - RBAC-protected staff AI requests
 * - Account-isolated conversation memory
 * - Context-aware follow-up questions
 * - Automatic conversation titles
 * - Request-ID based message idempotency
 * - Safe retry handling
 *
 * SECURITY:
 * - Never accept system prompts from clients.
 * - Never accept permission scopes from clients.
 * - Never accept conversation history from clients.
 * - All context is generated server-side.
 * - Conversation ownership is verified before access.
 * - Assistant messages can only be saved server-side.
 * - Guest/customer historical assistant responses are
 *   excluded from AI conversation memory.
 * - Account type is validated against generated context.
 */

final class AIClient
{
    private GroqClient $groq;
    private ConversationManager $conversations;
    private ContextBuilder $contextBuilder;
    private PromptBuilder $promptBuilder;

    private string $userType;
    private ?PermissionManager $permissionManager;

    private int $maxTokens;
    private float $temperature;

    /**
     * Constructor.
     */
    public function __construct(
        GroqClient $groq,
        ConversationManager $conversations,
        ContextBuilder $contextBuilder,
        PromptBuilder $promptBuilder,
        string $userType,
        ?PermissionManager $permissionManager = null,
        int $maxTokens = 800,
        float $temperature = 0.4
    ) {
        if (!in_array($userType, ['guest', 'customer', 'staff'], true)) {
            throw new InvalidArgumentException(
                'Invalid AI account type.'
            );
        }

        if ($userType === 'staff' && !$permissionManager) {
            throw new RuntimeException(
                'Staff permission manager is required.'
            );
        }

        if ($userType !== 'staff' && $permissionManager !== null) {
            throw new InvalidArgumentException(
                'Only staff AI can use staff permissions.'
            );
        }

        $this->groq = $groq;
        $this->conversations = $conversations;
        $this->contextBuilder = $contextBuilder;
        $this->promptBuilder = $promptBuilder;

        $this->userType = $userType;
        $this->permissionManager = $permissionManager;

        $this->maxTokens = max(1, min($maxTokens, 2000));
        $this->temperature = max(0, min($temperature, 2));
    }

    /**
     * =====================================================
     * MAIN CHAT METHOD
     * =====================================================
     *
     * conversationId = 0 creates a new conversation.
     *
     * requestId must remain identical for retries of the
     * same logical user submission.
     */

    public function sendMessage(
        string $message,
        int $conversationId = 0,
        ?string $requestId = null
    ): array {

        $message = trim($message);

        if ($message === '') {
            throw new InvalidArgumentException(
                'Message cannot be empty.'
            );
        }

        if (mb_strlen($message) > 4000) {
            throw new InvalidArgumentException(
                'Message exceeds the maximum allowed length.'
            );
        }

        /*
         * STEP 1:
         * Validate request ID.
         */

        if ($requestId !== null) {

            $requestId = strtolower(trim($requestId));

            if (!preg_match(
                '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
                $requestId
            )) {
                throw new InvalidArgumentException(
                    'Invalid request ID.'
                );
            }
        }

        /*
         * STEP 2:
         * Recover an existing request if available.
         */

        $userMessageId = 0;

        if ($requestId !== null) {

            $existingUserMessage =
                $this->conversations->findMessageByRequestId(
                    $requestId,
                    'user'
                );

            if ($existingUserMessage !== null) {

                $existingConversationId = (int) (
                    $existingUserMessage['conversation_id'] ?? 0
                );

                $existingContent = (string) (
                    $existingUserMessage['content']
                    ?? $existingUserMessage['message_content']
                    ?? ''
                );

                if (
                    $existingConversationId <= 0 ||
                    !hash_equals($existingContent, $message)
                ) {
                    throw new RuntimeException(
                        'Request ID is already associated with another message.'
                    );
                }

                if (!$this->conversations->ownsConversation(
                    $existingConversationId
                )) {
                    throw new RuntimeException(
                        'Conversation not found or access denied.'
                    );
                }

                if (
                    $conversationId > 0 &&
                    $conversationId !== $existingConversationId
                ) {
                    throw new RuntimeException(
                        'Request ID belongs to another conversation.'
                    );
                }

                $conversationId = $existingConversationId;

                /*
                 * Check whether an assistant response
                 * was already saved for this request.
                 */

                $existingAssistantMessage =
                    $this->conversations->findMessageByRequestId(
                        $requestId,
                        'assistant'
                    );

                if ($existingAssistantMessage !== null) {

                    /*
                     * Staff may retrieve their own completed
                     * response.
                     *
                     * Guest/customer cached assistant responses
                     * are not replayed. They may contain answers
                     * generated under an older or incorrect
                     * context configuration.
                     */

                    if ($this->userType === 'staff') {

                        return $this->buildStoredResponse(
                            $conversationId,
                            (int) $existingUserMessage['id'],
                            $existingAssistantMessage
                        );
                    }

                    return $this->buildUnavailableStoredResponse(
                        $conversationId,
                        (int) $existingUserMessage['id'],
                        $existingAssistantMessage
                    );
                }

                $userMessageId = (int) $existingUserMessage['id'];
            }
        }

        /*
         * STEP 3:
         * Create or verify conversation ownership.
         */

        if ($conversationId <= 0) {

            $conversationTitle = $this->generateConversationTitle(
                $message
            );

            $conversationId = $this->conversations->createConversation(
                $conversationTitle
            );

            if ($conversationId <= 0) {
                throw new RuntimeException(
                    'Unable to create conversation.'
                );
            }

        } else {

            if (!$this->conversations->ownsConversation($conversationId)) {
                throw new RuntimeException(
                    'Conversation not found or access denied.'
                );
            }
        }

        /*
         * STEP 4:
         * Save user message exactly once.
         */

        if ($userMessageId <= 0) {

            if ($requestId !== null) {

                $userMessageId =
                    $this->conversations->addMessageWithRequestId(
                        $conversationId,
                        'user',
                        $message,
                        $requestId,
                        'text'
                    );

            } else {

                $userMessageId = $this->conversations->addMessage(
                    $conversationId,
                    'user',
                    $message,
                    'text'
                );
            }
        }

        /*
         * STEP 5:
         * Generate trusted server-side hotel context.
         */

        $hotelContext = $this->contextBuilder->buildContext();

        if (!is_array($hotelContext)) {
            throw new RuntimeException(
                'Unable to generate hotel context.'
            );
        }

        /*
         * STEP 6:
         * Verify account type in generated context.
         *
         * This prevents a customer AI client from accidentally
         * receiving a guest or staff context.
         */

        $contextAccountType = $hotelContext['account_type'] ?? null;

        if (
            !is_string($contextAccountType) ||
            !hash_equals($this->userType, $contextAccountType)
        ) {
            error_log(
                '[HotelLux AI SECURITY] Account context mismatch.'
            );

            throw new RuntimeException(
                'AI account context validation failed.'
            );
        }

        /*
         * STEP 7:
         * Build account-specific system prompt.
         */

        $systemPrompt = $this->buildSystemPrompt($hotelContext);

        if (
            !is_string($systemPrompt) ||
            trim($systemPrompt) === ''
        ) {
            throw new RuntimeException(
                'Unable to generate AI system prompt.'
            );
        }

        /*
         * STEP 8:
         * Load conversation memory.
         */

        $history = $this->conversations->getHistory(
            $conversationId,
            30
        );

        if (!is_array($history)) {
            throw new RuntimeException(
                'Unable to retrieve conversation history.'
            );
        }

        /*
         * STEP 9:
         * Build account-isolated chat messages.
         */

        $messages = $this->buildChatMessages(
            $systemPrompt,
            $history
        );

        /*
         * STEP 10:
         * Request AI response.
         */

        $aiResponse = $this->groq->chat(
            $messages,
            $this->maxTokens,
            $this->temperature
        );

        if (
            !isset($aiResponse['content']) ||
            !is_string($aiResponse['content']) ||
            trim($aiResponse['content']) === ''
        ) {
            throw new RuntimeException(
                'AI service returned an invalid response.'
            );
        }

        $assistantContent = trim($aiResponse['content']);

        /*
         * STEP 11:
         * Save assistant response.
         */

        if (!defined('HOTELLUX_AI_SERVER_REQUEST')) {
            define('HOTELLUX_AI_SERVER_REQUEST', true);
        }

        if ($requestId !== null) {

            $assistantMessageId =
                $this->conversations->addMessageWithRequestId(
                    $conversationId,
                    'assistant',
                    $assistantContent,
                    $requestId,
                    'text',
                    isset($aiResponse['model'])
                        ? (string) $aiResponse['model']
                        : null,
                    (int) ($aiResponse['prompt_tokens'] ?? 0),
                    (int) ($aiResponse['completion_tokens'] ?? 0)
                );

        } else {

            $assistantMessageId = $this->saveAssistantMessage(
                $conversationId,
                $assistantContent,
                $aiResponse
            );
        }

        /*
         * STEP 12:
         * Return structured response.
         */

        return [
            'success' => true,

            'user_type' => $this->userType,

            'conversation_id' => $conversationId,

            'user_message_id' => $userMessageId,

            'assistant_message_id' => $assistantMessageId,

            'assistant_message' => $assistantContent,

            'model' => $aiResponse['model'] ?? null,

            'usage' => [
                'prompt_tokens' => (int) (
                    $aiResponse['prompt_tokens'] ?? 0
                ),

                'completion_tokens' => (int) (
                    $aiResponse['completion_tokens'] ?? 0
                ),

                'total_tokens' => (int) (
                    $aiResponse['total_tokens'] ??
                    (
                        (int) ($aiResponse['prompt_tokens'] ?? 0) +
                        (int) ($aiResponse['completion_tokens'] ?? 0)
                    )
                )
            ]
        ];
    }

    /**
     * =====================================================
     * STORED RESPONSE BUILDER
     * =====================================================
     *
     * Used for authenticated staff retry recovery.
     */

    private function buildStoredResponse(
        int $conversationId,
        int $userMessageId,
        array $assistantMessage
    ): array {

        $content = (string) (
            $assistantMessage['content']
            ?? $assistantMessage['message_content']
            ?? ''
        );

        if (trim($content) === '') {
            throw new RuntimeException(
                'Stored assistant response is invalid.'
            );
        }

        return [
            'success' => true,

            'user_type' => $this->userType,

            'conversation_id' => $conversationId,

            'user_message_id' => $userMessageId,

            'assistant_message_id' => (int) (
                $assistantMessage['id'] ?? 0
            ),

            'assistant_message' => $content,

            'model' => $assistantMessage['model_name'] ?? null,

            'usage' => [
                'prompt_tokens' => (int) (
                    $assistantMessage['prompt_tokens'] ?? 0
                ),

                'completion_tokens' => (int) (
                    $assistantMessage['completion_tokens'] ?? 0
                ),

                'total_tokens' => (
                    (int) ($assistantMessage['prompt_tokens'] ?? 0) +
                    (int) ($assistantMessage['completion_tokens'] ?? 0)
                )
            ]
        ];
    }

    /**
     * =====================================================
     * SAFE STORED RESPONSE FOR NON-STAFF
     * =====================================================
     *
     * Never replay an old cached assistant response to
     * guests or customers.
     *
     * The original database message is not deleted here.
     */

    private function buildUnavailableStoredResponse(
        int $conversationId,
        int $userMessageId,
        array $assistantMessage
    ): array {

        return [
            'success' => true,

            'user_type' => $this->userType,

            'conversation_id' => $conversationId,

            'user_message_id' => $userMessageId,

            'assistant_message_id' => (int) (
                $assistantMessage['id'] ?? 0
            ),

            'assistant_message' =>
                'This previous response is unavailable. Please start a new conversation to continue securely.',

            'model' => null,

            'usage' => [
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0
            ]
        ];
    }

    /**
     * =====================================================
     * SYSTEM PROMPT GENERATION
     * =====================================================
     */

    private function buildSystemPrompt(array $hotelContext): string
    {
        if ($this->userType === 'guest') {

            return $this->promptBuilder->buildGuestPrompt(
                $hotelContext
            );
        }

        if ($this->userType === 'customer') {

            return $this->promptBuilder->buildCustomerPrompt(
                $hotelContext
            );
        }

        if (!$this->permissionManager) {
            throw new RuntimeException(
                'Staff permission manager is unavailable.'
            );
        }

        $role = $this->permissionManager->getRole();

        $permissionScope = $this->permissionManager->getAccessScope();

        return $this->promptBuilder->buildStaffPrompt(
            $hotelContext,
            $role,
            $permissionScope
        );
    }

    /**
     * =====================================================
     * CHAT HISTORY BUILDER
     * =====================================================
     *
     * STAFF:
     * - User and assistant history is retained.
     *
     * CUSTOMER:
     * - Only historical user messages are retained.
     *
     * GUEST:
     * - Only historical user messages are retained.
     *
     * Reason:
     * An assistant response saved under an older or
     * incorrectly configured context must not be trusted
     * as a source of information in a later AI request.
     */

    private function buildChatMessages(
        string $systemPrompt,
        array $history
    ): array {

        $messages = [
            [
                'role' => 'system',
                'content' => $systemPrompt
            ]
        ];

        foreach ($history as $row) {

            if (!is_array($row)) {
                continue;
            }

            $sender = $row['role']
                ?? $row['sender']
                ?? null;

            $content = $row['content']
                ?? $row['message_content']
                ?? null;

            if (
                !is_string($sender) ||
                !is_string($content)
            ) {
                continue;
            }

            $sender = trim($sender);
            $content = trim($content);

            if (!in_array($sender, ['user', 'assistant'], true)) {
                continue;
            }

            if ($content === '') {
                continue;
            }

            /*
             * Guest/customer assistant history is untrusted.
             * Exclude it entirely from future AI prompts.
             */

            if (
                $this->userType !== 'staff' &&
                $sender === 'assistant'
            ) {
                continue;
            }

            $messages[] = [
                'role' => $sender,
                'content' => $content
            ];
        }

        return $messages;
    }

    /**
     * =====================================================
     * ASSISTANT MESSAGE PERSISTENCE
     * =====================================================
     */

    private function saveAssistantMessage(
        int $conversationId,
        string $content,
        array $aiResponse
    ): int {

        if (!defined('HOTELLUX_AI_SERVER_REQUEST')) {
            define('HOTELLUX_AI_SERVER_REQUEST', true);
        }

        return $this->conversations->addMessage(
            $conversationId,
            'assistant',
            $content,
            'text',
            isset($aiResponse['model'])
                ? (string) $aiResponse['model']
                : null,
            (int) ($aiResponse['prompt_tokens'] ?? 0),
            (int) ($aiResponse['completion_tokens'] ?? 0)
        );
    }

    /**
     * =====================================================
     * AUTOMATIC CONVERSATION TITLE
     * =====================================================
     */

    private function generateConversationTitle(string $message): string
    {
        $message = trim($message);

        if ($message === '') {
            return 'New Conversation';
        }

        $message = preg_replace('/\s+/u', ' ', $message);

        if (!is_string($message) || $message === '') {
            return 'New Conversation';
        }

        $message = preg_replace(
            '/^(hi|hello|hey|please|can you|could you|would you|i want to|i would like to)\s+/iu',
            '',
            $message
        );

        $message = trim((string) $message);

        if ($message === '') {
            return 'HotelLux Conversation';
        }

        $message = preg_replace('/[?!.,;:]+$/u', '', $message);

        $words = preg_split('/\s+/u', $message);

        if (!is_array($words)) {
            return 'HotelLux Conversation';
        }

        $titleWords = [];

        foreach ($words as $word) {

            if (count($titleWords) >= 9) {
                break;
            }

            $titleWords[] = $word;
        }

        $title = implode(' ', $titleWords);

        if (mb_strlen($title) > 55) {

            $title = mb_substr($title, 0, 52);

            $lastSpace = mb_strrpos($title, ' ');

            if ($lastSpace !== false) {
                $title = mb_substr($title, 0, $lastSpace);
            }

            $title .= '...';
        }

        return $title !== ''
            ? $title
            : 'HotelLux Conversation';
    }
}
