<?php

/**
 * =========================================================
 * HOTEL LUX - AI CLIENT
 * =========================================================
 *
 * Central orchestration layer for HotelLux AI.
 *
 * Supported:
 * - Guest AI requests
 * - Customer AI requests
 * - Staff AI requests
 * - Conversation memory
 * - Context-aware follow-up questions
 * - Meaningful automatic conversation titles
 *
 * SECURITY:
 * - Never accept system prompts from clients.
 * - Never accept permission scopes from clients.
 * - Never accept conversation history from clients.
 * - All context is generated server-side.
 * - Conversation ownership is verified before access.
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
     * Pass conversation ID = 0 to create a new conversation.
     *
     * Conversation memory is loaded from the database.
     */

    public function sendMessage(
        string $message,
        int $conversationId = 0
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
         * Create or verify conversation ownership.
         */

        if ($conversationId <= 0) {

            $conversationTitle = $this->generateConversationTitle(
                $message
            );

            $conversationId = $this->conversations->createConversation(
                $conversationTitle
            );

        } else {

            if (!$this->conversations->ownsConversation($conversationId)) {
                throw new RuntimeException(
                    'Conversation not found or access denied.'
                );
            }
        }

        /*
         * STEP 2:
         * Generate trusted server-side hotel context.
         */

        $hotelContext = $this->contextBuilder->buildContext();

        if (!is_array($hotelContext)) {
            throw new RuntimeException(
                'Unable to generate hotel context.'
            );
        }

        /*
         * STEP 3:
         * Build account-specific system prompt.
         */

        $systemPrompt = $this->buildSystemPrompt($hotelContext);

        /*
         * STEP 4:
         * Save the new user message.
         */

        $userMessageId = $this->conversations->addMessage(
            $conversationId,
            'user',
            $message,
            'text'
        );

        /*
         * STEP 5:
         * Load conversation memory from the database.
         *
         * The AI receives the latest 30 stored messages.
         * This includes the current user message.
         *
         * Client-provided history is never accepted.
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
         * STEP 6:
         * Build context-aware AI messages.
         */

        $messages = $this->buildChatMessages(
            $systemPrompt,
            $history
        );

        /*
         * STEP 7:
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
         * STEP 8:
         * Save assistant response.
         */

        $assistantMessageId = $this->saveAssistantMessage(
            $conversationId,
            $assistantContent,
            $aiResponse
        );

        /*
         * STEP 9:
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
                    $aiResponse['total_tokens'] ?? 0
                )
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
        /*
         * GUEST PROMPT
         */

        if ($this->userType === 'guest') {
            return $this->promptBuilder->buildGuestPrompt(
                $hotelContext
            );
        }

        /*
         * CUSTOMER PROMPT
         */

        if ($this->userType === 'customer') {
            return $this->promptBuilder->buildCustomerPrompt(
                $hotelContext
            );
        }

        /*
         * STAFF PROMPT
         */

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
     * Supports the current ConversationManager structure:
     *
     * [
     *     'id' => 1,
     *     'role' => 'user',
     *     'content' => 'Hello',
     *     'created_at' => '...'
     * ]
     *
     * Legacy field names are also supported for compatibility.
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

            /*
             * Current database result fields.
             * Legacy fallback fields are supported too.
             */

            $sender = $row['role']
                ?? $row['sender']
                ?? null;

            $content = $row['content']
                ?? $row['message_content']
                ?? null;

            if (!is_string($sender) || !is_string($content)) {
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
     *
     * Generates a concise title from the first user message.
     * No extra AI request or API cost is required.
     */

    private function generateConversationTitle(string $message): string
    {
        $message = trim($message);

        if ($message === '') {
            return 'New Conversation';
        }

        /*
         * Normalize whitespace.
         */

        $message = preg_replace('/\s+/u', ' ', $message);

        if (!is_string($message) || $message === '') {
            return 'New Conversation';
        }

        /*
         * Remove common conversational openings.
         */

        $message = preg_replace(
            '/^(hi|hello|hey|please|can you|could you|would you|i want to|i would like to)\s+/iu',
            '',
            $message
        );

        $message = trim((string) $message);

        if ($message === '') {
            return 'HotelLux Conversation';
        }

        /*
         * Remove trailing question marks and unnecessary punctuation.
         */

        $message = preg_replace('/[?!.,;:]+$/u', '', $message);

        /*
         * Limit title length while preserving complete words.
         */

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

        /*
         * Keep titles readable and within database-friendly length.
         */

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
