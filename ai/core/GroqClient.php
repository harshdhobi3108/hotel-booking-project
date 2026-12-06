
<?php

/**
 * =========================================================
 * HOTEL LUX - GROQ API CLIENT
 * =========================================================
 *
 * Server-side Groq chat-completions client.
 *
 * Requires:
 * - PHP cURL extension
 * - GROQ_API_KEY in .env
 * - GROQ_MODEL in .env
 */

final class GroqClient
{
    private string $apiKey;
    private string $model;
    private string $endpoint;
    private int $timeout;

    public function __construct(
        ?string $model = null,
        int $timeout = 30
    ) {
        $apiKey = $_ENV['GROQ_API_KEY']
            ?? getenv('GROQ_API_KEY')
            ?? '';

        $configuredModel = $_ENV['GROQ_MODEL']
            ?? getenv('GROQ_MODEL')
            ?? '';

        if (!is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException(
                'Groq API key is not configured.'
            );
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'PHP cURL extension is not enabled.'
            );
        }

        $selectedModel = $model ?? $configuredModel;

        if (
            !is_string($selectedModel) ||
            trim($selectedModel) === ''
        ) {
            throw new RuntimeException(
                'Groq model is not configured.'
            );
        }

        $this->apiKey = trim($apiKey);
        $this->model = trim($selectedModel);

        $this->endpoint =
            'https://api.groq.com/openai/v1/chat/completions';

        $this->timeout = max(5, min($timeout, 60));
    }

    /**
     * Send messages to Groq.
     */
    public function chat(
        array $messages,
        int $maxTokens = 800,
        float $temperature = 0.4
    ): array {

        if (empty($messages)) {
            throw new InvalidArgumentException(
                'At least one chat message is required.'
            );
        }

        $maxTokens = max(1, min($maxTokens, 2000));
        $temperature = max(0, min($temperature, 2));

        $payload = [
            'model' => $this->model,
            'messages' => $this->validateMessages($messages),
            'max_completion_tokens' => $maxTokens,
            'temperature' => $temperature
        ];

        $jsonPayload = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

        if ($jsonPayload === false) {
            throw new RuntimeException(
                'Unable to encode Groq request.'
            );
        }

        $curl = curl_init($this->endpoint);

        if ($curl === false) {
            throw new RuntimeException(
                'Unable to initialize AI connection.'
            );
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $this->timeout,

            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey
            ],

            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ]);

        $responseBody = curl_exec($curl);

        $curlErrorNumber = curl_errno($curl);

        $httpStatus = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        if ($responseBody === false || $curlErrorNumber !== 0) {
            throw new RuntimeException(
                'Unable to connect to the AI service.'
            );
        }

        $response = json_decode($responseBody, true);

        if (!is_array($response)) {
            throw new RuntimeException(
                'The AI service returned an invalid response.'
            );
        }

        if ($httpStatus < 200 || $httpStatus >= 300) {
            throw new RuntimeException(
                'The AI service request failed. HTTP status: ' .
                $httpStatus
            );
        }

        $content =
            $response['choices'][0]['message']['content'] ?? null;

        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException(
                'The AI service returned an empty response.'
            );
        }

        return [
            'content' => trim($content),

            'model' => (string) (
                $response['model'] ?? $this->model
            ),

            'prompt_tokens' => (int) (
                $response['usage']['prompt_tokens'] ?? 0
            ),

            'completion_tokens' => (int) (
                $response['usage']['completion_tokens'] ?? 0
            ),

            'total_tokens' => (int) (
                $response['usage']['total_tokens'] ?? 0
            )
        ];
    }

    /**
     * Validate chat messages.
     */
    private function validateMessages(array $messages): array
    {
        $allowedRoles = [
            'system',
            'user',
            'assistant'
        ];

        $validated = [];

        foreach ($messages as $message) {

            if (
                !is_array($message) ||
                !isset($message['role'], $message['content']) ||
                !is_string($message['role']) ||
                !is_string($message['content'])
            ) {
                throw new InvalidArgumentException(
                    'Invalid chat message format.'
                );
            }

            $role = $message['role'];
            $content = trim($message['content']);

            if (!in_array($role, $allowedRoles, true)) {
                throw new InvalidArgumentException(
                    'Unsupported chat message role.'
                );
            }

            if ($content === '') {
                continue;
            }

            $validated[] = [
                'role' => $role,
                'content' => $content
            ];
        }

        if (empty($validated)) {
            throw new InvalidArgumentException(
                'No valid chat messages were provided.'
            );
        }

        return $validated;
    }
}
