# Entregable 1: Integración del Asistente IA y Arquitectura BFF
## Sistema de Gestión de Talleres Automotrices (Laravel 13 / PHP 8.5 / MySQL 8.4 LTS)

---

### 1. Resumen y Arquitectura BFF (Backend for Frontend) para IA

En el marco del Sprint 3, se implementó la arquitectura **Backend for Frontend (BFF)** orientada a la integración de capacidades cognitivas mediante modelos de lenguaje masivo (LLM). El propósito fundamental del BFF es aislar el frontend existente de la complejidad de comunicación con proveedores externos de IA, centralizando la autenticación, la validación estricta de esquemas de entrada y salida, la auditoría, y la resiliencia operativa ante fallos de conectividad.

```
┌─────────────────────────────────────────────────────────────────────────┐
│                      FRONTEND / CLIENTE WEB (REACT)                     │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │ JSON + Bearer Token
                                     ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                   CAPA API / BFF (/api/v1/ai/...)                       │
│  - Autenticación Sanctum (auth:sanctum)                                 │
│  - Validación de Rol RBAC (role:admin,receptionist)                     │
│  - AiController (Orquestación del flujo)                                │
└────────┬───────────────────────────────────────────────────────┬────────┘
         │                                                       │
         ▼                                                       ▼
┌───────────────────────────────────┐   ┌─────────────────────────────────┐
│       PiiSanitizerService         │   │         OpenAiAdapter           │
│  - Expurgación de Cédulas         │   │  - Http::timeout(30)            │
│  - Expurgación de Teléfonos       │   │  - Http::retry(1, 1000)         │
│  - Expurgación de Correos         │   │  - OpenAI Chat Completions API  │
│  - Expurgación de Direcciones     │   │  - JSON Schema Enforcement      │
└───────────────────────────────────┘   └────────────────┬────────────────┘
                                                         │
                                                         ▼
                                        ┌─────────────────────────────────┐
                                        │      Proveedor Externo LLM      │
                                        │      (OpenAI / GPT-4o)          │
                                        └─────────────────────────────────┘
```

---

### 2. Contratos e Implementación desacoplada

Para cumplir con el principio de inversión de dependencias (DIP) de SOLID, se definió un contrato agnóstico al proveedor que permite sustituir el modelo o proveedor de IA en el futuro sin modificar los controladores de la aplicación:

#### 2.1. Contrato `AiProviderInterface`
Ubicación: `app/Services/Ai/Contracts/AiProviderInterface.php`

```php
<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

interface AiProviderInterface
{
    /**
     * Generar historia de usuario técnica estructurada en JSON.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function generateUserStory(string $prompt, array $context = []): array;

    /**
     * Generar documentación técnica de endpoints o módulos estructurada en JSON.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function generateDocs(string $prompt, array $context = []): array;
}
```

#### 2.2. Adaptador `OpenAiAdapter`
Ubicación: `app/Services/Ai/Adapters/OpenAiAdapter.php`

Implementa la conexión directa con el endpoint `https://api.openai.com/v1/chat/completions` utilizando el cliente HTTP nativo de Laravel, con soporte de:
- Modo JSON estricto (`response_format: {"type": "json_object"}`).
- Temperatura baja (`0.2`) para respuestas técnicas altamente deterministas.
- Prompt del sistema optimizado para terminología automotriz y metodologías ágiles.
- Enlace en contenedor de servicios registrado en `AppServiceProvider`:
  ```php
  $this->app->bind(AiProviderInterface::class, OpenAiAdapter::class);
  ```

---

### 3. Parámetros de Configuración y Resiliencia

El acceso y comportamiento del adaptador se parametrizan en `config/services.php`:

```php
'openai' => [
    'key' => env('OPENAI_API_KEY'),
    'model' => env('OPENAI_MODEL', 'gpt-4o'),
    'timeout' => (int) env('OPENAI_TIMEOUT', 30),
],
```

#### Estrategia de Resiliencia ante Fallos:
1. **Timeout Estricto:** Se fija una ventana máxima de 30 segundos (`Http::timeout(30)`). Si la API de OpenAI supera dicho umbral, se cancela la petición para no agotar los workers de PHP-FPM / Apache.
2. **Reintentos Limitados:** Se ejecuta un único reintento tras una pausa de 1000 ms (`retry(1, 1000)`), previniendo tormentas de peticiones.
3. **Excepción Personalizada:** Ante cualquier caída de red o timeout se lanza `AiServiceUnavailableException`, la cual es capturada para generar una respuesta controlada con código **HTTP 503 Service Unavailable**.

---

### 4. Endpoints BFF Implementados

Ambos endpoints están protegidos por el middleware `auth:sanctum` y restringidos a los roles de gestión (`role:admin,receptionist`).

#### 4.1. Generación de Historias de Usuario Técnicas
- **Ruta:** `POST /api/v1/ai/generate-user-story`
- **Request Body:**
  ```json
  {
    "prompt": "Requerimiento para el diagnóstico del sistema de frenos ABS en camioneta Toyota Hilux 2022",
    "module_name": "orders"
  }
  ```
- **Respuesta Exitosa (HTTP 200 OK):**
  ```json
  {
    "success": true,
    "message": "Historia de usuario técnica generada exitosamente por el Asistente IA.",
    "data": {
      "title": "Diagnóstico y Purga del Módulo de Frenos ABS",
      "user_story": "Como mecánico jefe quiero escanear el módulo ABS y medir presiones de línea para determinar si existe fuga o fallo electrónico.",
      "acceptance_criteria": [
        "Lectura completa de códigos DTC sin comunicación truncada.",
        "Inspección de nivel y punto de ebullición del líquido de frenos DOT 4.",
        "Prueba de actuadores de válvulas solenoides en banco de diagnóstico."
      ],
      "technical_notes": "Requiere escáner OBD-II con protocolo ISO 14229 y multímetro automotriz calibrado."
    }
  }
  ```

#### 4.2. Generación de Documentación Técnica de Arquitectura
- **Ruta:** `POST /api/v1/ai/generate-docs`
- **Request Body:**
  ```json
  {
    "prompt": "Documentar el endpoint de asignación de mecánicos a una orden de servicio",
    "module_name": "orders"
  }
  ```
- **Respuesta Exitosa (HTTP 200 OK):**
  ```json
  {
    "success": true,
    "message": "Documentación técnica generada exitosamente por el Asistente IA.",
    "data": {
      "title": "Especificación de Asignación de Mecánicos",
      "summary": "Permite asociar personal técnico activo a una orden de servicio en curso respetando la restricción UNIQUE.",
      "endpoints": [
        {
          "method": "POST",
          "path": "/api/v1/orders/{order}/mechanics",
          "description": "Vincula el mecánico indicado validando su estado operativo activo y evitando asignaciones duplicadas."
        }
      ],
      "security_notes": "Exclusivo para roles admin y receptionist. Requiere Bearer Token con scope de escritura."
    }
  }
  ```

---

### 5. Manejo de Excepciones y Continuidad Operativa

Una falla o indisponibilidad en la infraestructura de OpenAI jamás interrumpe la operación diaria del taller automotriz.

```json
{
  "success": false,
  "message": "El servicio de Inteligencia Artificial no se encuentra disponible temporalmente."
}
```

- **Código HTTP:** `503 Service Unavailable`
- **Impacto en el Taller:** Cero. Las recepcionistas y administradores pueden continuar creando clientes, registrando vehículos, abriendo órdenes y cobrando servicios de manera 100 % ininterrumpida.

---

### 6. Telemetría y Auditoría en la Tabla `ai_generations`

Cada invocación al asistente de IA, sea exitosa o fallida, queda registrada de forma inmutable en la base de datos MySQL 8.4 para fines de monitoreo de costos, auditoría de tokens y análisis de rendimiento:

- **Estructura de `ai_generations`:**
  - `id`: Clave primaria autoincremental.
  - `user_id`: Identificador del usuario que solicitó la generación (FK a `users`).
  - `module_name`: Módulo funcional de contexto (`orders`, `vehicles`, `clients`, `general`).
  - `generation_type`: Tipo de artefacto (`user_story` o `documentation`).
  - `prompt`: Texto de entrada una vez aplicado el proceso de sanitización de datos personales.
  - `generated_content`: JSON resultante entregado por el LLM.
  - `provider`: Nombre del proveedor (`openai`).
  - `model`: Modelo utilizado (`gpt-4o`).
  - `execution_time_ms`: Tiempo de respuesta medido en milisegundos.
  - `status`: Estado de la petición (`success`, `timeout`, `failed`).
  - `error_message`: Detalle técnico del error en caso de fallo.
  - `created_at` y `updated_at`: Marcas de tiempo del evento.
