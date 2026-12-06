<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\ClientRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ClientRequestController extends BaseApiController
{
    /**
     * Lista las solicitudes enviadas desde el portal de clientes para el panel administrativo.
     */
    public function index(): JsonResponse
    {
        $requests = ClientRequest::query()
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $pendingCount = ClientRequest::query()
            ->where('status', 'Pendiente')
            ->count();

        return $this->success([
            'items' => $requests,
            'pending_count' => $pendingCount,
        ], 'Solicitudes de clientes obtenidas.');
    }

    /**
     * Registra una nueva solicitud enviada por un cliente desde la web pública.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'plate' => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'El nombre del cliente es obligatorio.',
            'phone.required' => 'El teléfono de contacto es obligatorio.',
        ]);

        $clientRequest = ClientRequest::create([
            'name' => trim((string) $validated['name']),
            'phone' => trim((string) $validated['phone']),
            'plate' => isset($validated['plate']) && trim((string) $validated['plate']) !== ''
                ? strtoupper(trim((string) $validated['plate']))
                : null,
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'status' => 'Pendiente',
            'source' => 'portal_cliente',
        ]);

        return $this->success($clientRequest, 'Solicitud recibida y enviada al panel administrativo.', Response::HTTP_CREATED);
    }

    /**
     * Actualiza el estado de una solicitud en el panel administrativo.
     */
    public function updateStatus(Request $request, ClientRequest $clientRequest): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:Pendiente,Confirmada,En Proceso,Atendida'],
        ]);

        $clientRequest->update([
            'status' => $validated['status'],
        ]);

        return $this->success($clientRequest, 'Estado de la solicitud actualizado.');
    }
}
