<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\ClientRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientRequestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_submit_request_and_admin_can_fetch_and_update_status(): void
    {
        $createRes = $this->postJson('/api/v1/client-requests', [
            'name' => 'Mariana López',
            'phone' => '+573112223344',
            'plate' => 'qwj-34j',
            'description' => 'Mazda 3 2021 - Revisión de frenos delanteros.',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Mariana López')
            ->assertJsonPath('data.plate', 'QWJ-34J')
            ->assertJsonPath('data.status', 'Pendiente');

        $requestId = $createRes->json('data.id');

        $listRes = $this->getJson('/api/v1/client-requests');
        $listRes->assertOk()
            ->assertJsonPath('data.pending_count', 1)
            ->assertJsonFragment(['name' => 'Mariana López']);

        $updateRes = $this->patchJson("/api/v1/client-requests/{$requestId}/status", [
            'status' => 'Confirmada',
        ]);
        $updateRes->assertOk()
            ->assertJsonPath('data.status', 'Confirmada');

        $this->assertDatabaseHas('client_requests', [
            'id' => $requestId,
            'status' => 'Confirmada',
        ]);

        $this->getJson('/api/v1/client-requests')
            ->assertOk()
            ->assertJsonPath('data.pending_count', 0);
    }

    public function test_client_request_validates_required_fields(): void
    {
        $this->postJson('/api/v1/client-requests', [
            'name' => '',
            'phone' => '',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'phone']);

        $this->assertSame(0, ClientRequest::count());
    }
}
