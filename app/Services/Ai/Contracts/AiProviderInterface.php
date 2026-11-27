<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

interface AiProviderInterface
{
    /**
     * Genera una historia de usuario técnica estructurada a partir de un requerimiento.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generateUserStory(string $prompt, array $context = []): array;

    /**
     * Genera documentación técnica a partir de requerimientos o código.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function generateDocs(string $prompt, array $context = []): array;
}
