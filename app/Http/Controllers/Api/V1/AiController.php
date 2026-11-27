<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AiServiceUnavailableException;
use App\Models\AiGeneration;
use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\PiiSanitizerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AiController extends BaseApiController
{
    public function __construct(
        protected AiProviderInterface $aiProvider,
        protected PiiSanitizerService $piiSanitizer
    ) {}

    /**
     * BFF Endpoint para generación de historias de usuario técnicas con IA.
     */
    public function generateUserStory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:5', 'max:4000'],
            'module_name' => ['nullable', 'string', 'max:50'],
        ]);

        $rawPrompt = (string) $validated['prompt'];
        $moduleName = (string) ($validated['module_name'] ?? 'general');
        $user = $request->user();

        // 1. Sanitización Pre-Prompt (Ley 1581 de 2012 de Protección de Datos Personales)
        $sanitizedPrompt = $this->piiSanitizer->sanitize($rawPrompt);

        $startTime = microtime(true);

        try {
            // 2. Ejecución con Adaptador de IA (Timeout 30s + Retry 1)
            $result = $this->aiProvider->generateUserStory($sanitizedPrompt, [
                'user_id' => $user?->id,
                'module_name' => $moduleName,
            ]);

            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            // 3. Registro de auditoría y telemetría
            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'user_story',
                'prompt' => $sanitizedPrompt,
                'generated_content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => 'success',
            ]);

            return $this->success(
                $result,
                'Historia de usuario técnica generada exitosamente por el Asistente IA.'
            );
        } catch (AiServiceUnavailableException $e) {
            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'user_story',
                'prompt' => $sanitizedPrompt,
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => str_contains(strtolower($e->getMessage()), 'tiempo de espera') ? 'timeout' : 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return $this->error(
                'El servicio de Inteligencia Artificial no se encuentra disponible temporalmente.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        } catch (Throwable $e) {
            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'user_story',
                'prompt' => $sanitizedPrompt,
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return $this->error(
                'Fallo controlado del Asistente de IA. La operatividad del taller continúa intacta.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        }
    }

    /**
     * BFF Endpoint para generación de documentación técnica de arquitectura y endpoints.
     */
    public function generateDocs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:5', 'max:4000'],
            'module_name' => ['nullable', 'string', 'max:50'],
        ]);

        $rawPrompt = (string) $validated['prompt'];
        $moduleName = (string) ($validated['module_name'] ?? 'general');
        $user = $request->user();

        // 1. Sanitización Pre-Prompt (Ley 1581 de 2012)
        $sanitizedPrompt = $this->piiSanitizer->sanitize($rawPrompt);

        $startTime = microtime(true);

        try {
            // 2. Ejecución con Adaptador de IA
            $result = $this->aiProvider->generateDocs($sanitizedPrompt, [
                'user_id' => $user?->id,
                'module_name' => $moduleName,
            ]);

            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            // 3. Registro de auditoría y telemetría
            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'technical_doc',
                'prompt' => $sanitizedPrompt,
                'generated_content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => 'success',
            ]);

            return $this->success(
                $result,
                'Documentación técnica generada exitosamente por el Asistente IA.'
            );
        } catch (AiServiceUnavailableException $e) {
            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'technical_doc',
                'prompt' => $sanitizedPrompt,
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => str_contains(strtolower($e->getMessage()), 'tiempo de espera') ? 'timeout' : 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return $this->error(
                'El servicio de Inteligencia Artificial no se encuentra disponible temporalmente.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        } catch (Throwable $e) {
            $executionTimeMs = (int) round((microtime(true) - $startTime) * 1000);

            AiGeneration::create([
                'user_id' => $user?->id,
                'module_name' => $moduleName,
                'generation_type' => 'technical_doc',
                'prompt' => $sanitizedPrompt,
                'provider' => 'openai',
                'model' => config('services.openai.model', 'gpt-4o'),
                'execution_time_ms' => $executionTimeMs,
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return $this->error(
                'Fallo controlado del Asistente de IA. La operatividad del taller continúa intacta.',
                Response::HTTP_SERVICE_UNAVAILABLE
            );
        }
    }
}
