<?php

declare(strict_types=1);

namespace App\Services\Ai\Adapters;

use App\Exceptions\AiServiceUnavailableException;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenAiAdapter implements AiProviderInterface
{
    protected string $apiKey;

    protected string $model;

    protected int $timeout;

    public function __construct(
        ?string $apiKey = null,
        ?string $model = null,
        ?int $timeout = null
    ) {
        $this->apiKey = $apiKey ?? (string) config('services.openai.key', '');
        $this->model = $model ?? (string) config('services.openai.model', 'gpt-4o');
        $this->timeout = $timeout ?? (int) config('services.openai.timeout', 30);
    }

    public function generateUserStory(string $prompt, array $context = []): array
    {
        $systemPrompt = 'Eres un Asistente Experto en Metodologías Ágiles e Ingeniería de Software para Talleres Automotrices. '
            .'Genera una historia de usuario técnica estructurada en formato JSON estricto con las siguientes claves: '
            .'title (string), user_story (string con formato Como/Quiero/Para), acceptance_criteria (array de strings), technical_notes (string).';

        $response = $this->callOpenAi($systemPrompt, $prompt);

        return $this->sanitizeAndValidateUserStory($response);
    }

    public function generateDocs(string $prompt, array $context = []): array
    {
        $systemPrompt = 'Eres un Asistente Experto en Documentación de Arquitectura de Software y API REST para Talleres Automotrices. '
            .'Genera documentación técnica estructurada en formato JSON estricto con las siguientes claves: '
            .'title (string), summary (string), endpoints (array de objetos con method, path, description), security_notes (string).';

        $response = $this->callOpenAi($systemPrompt, $prompt);

        return $this->sanitizeAndValidateDocs($response);
    }

    /**
     * Ejecuta llamada HTTP hacia la API de OpenAI con resiliencia y timeout estricto de 30s.
     *
     * @return array<string, mixed>
     */
    protected function callOpenAi(string $systemPrompt, string $userPrompt): array
    {
        try {
            $response = Http::timeout($this->timeout)
                ->retry(1, 1000)
                ->withToken($this->apiKey)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'response_format' => ['type' => 'json_object'],
                    'temperature' => 0.2,
                ]);

            if ($response->failed()) {
                Log::warning('OpenAI API request failed with status '.$response->status().': '.$response->body());
                throw new AiServiceUnavailableException('El proveedor de IA respondió con un error de servicio.');
            }

            $json = $response->json();
            $content = $json['choices'][0]['message']['content'] ?? null;

            if (! $content) {
                throw new AiServiceUnavailableException('Respuesta vacía o inválida del proveedor de IA.');
            }

            $decoded = json_decode((string) $content, true);

            if (! is_array($decoded)) {
                throw new AiServiceUnavailableException('El contenido devuelto por la IA no cumple con el esquema JSON requerido.');
            }

            return $decoded;
        } catch (ConnectionException $e) {
            Log::error('OpenAI Connection Timeout / Error: '.$e->getMessage());
            throw new AiServiceUnavailableException('Tiempo de espera agotado al conectar con el servicio de IA (30s).', 503, $e);
        } catch (AiServiceUnavailableException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('OpenAI Error: '.$e->getMessage());
            throw new AiServiceUnavailableException('Error en la comunicación con el servicio de Inteligencia Artificial.', 503, $e);
        }
    }

    /**
     * Sanitización post-respuesta y escape XSS de la historia de usuario.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function sanitizeAndValidateUserStory(array $data): array
    {
        return [
            'title' => $this->escapeXss((string) ($data['title'] ?? 'Historia de Usuario')),
            'user_story' => $this->escapeXss((string) ($data['user_story'] ?? '')),
            'acceptance_criteria' => array_map(
                fn ($item) => $this->escapeXss((string) $item),
                (array) ($data['acceptance_criteria'] ?? [])
            ),
            'technical_notes' => $this->escapeXss((string) ($data['technical_notes'] ?? '')),
        ];
    }

    /**
     * Sanitización post-respuesta y escape XSS de documentación técnica.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function sanitizeAndValidateDocs(array $data): array
    {
        return [
            'title' => $this->escapeXss((string) ($data['title'] ?? 'Documentación Técnica')),
            'summary' => $this->escapeXss((string) ($data['summary'] ?? '')),
            'endpoints' => array_map(function ($ep) {
                if (! is_array($ep)) {
                    return ['description' => $this->escapeXss((string) $ep)];
                }

                return [
                    'method' => $this->escapeXss((string) ($ep['method'] ?? 'GET')),
                    'path' => $this->escapeXss((string) ($ep['path'] ?? '')),
                    'description' => $this->escapeXss((string) ($ep['description'] ?? '')),
                ];
            }, (array) ($data['endpoints'] ?? [])),
            'security_notes' => $this->escapeXss((string) ($data['security_notes'] ?? '')),
        ];
    }

    protected function escapeXss(string $value): string
    {
        return htmlspecialchars(strip_tags($value), ENT_QUOTES, 'UTF-8');
    }
}
