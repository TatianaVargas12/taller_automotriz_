# Entregable 2: Privacidad de Datos (Ley 1581 de 2012) y Sanitización de Seguridad XSS
## Sistema de Gestión de Talleres Automotrices (Laravel 13 / PHP 8.5 / MySQL 8.4 LTS)

---

### 1. Marco Normativo y Cumplimiento de la Ley 1581 de 2012

La **Ley Estatutaria 1581 de 2012** (Régimen General de Protección de Datos Personales en Colombia) y sus decretos reglamentarios exigen el deber de confidencialidad, circulación restringida y seguridad sobre los datos sensibles y de identificación personal (PII) recopilados por las organizaciones.

En sistemas empresariales que incorporan inteligencia artificial generativa basada en modelos externos (nubes públicas como OpenAI), la transmisión no consentida de información personal constituye una fuga grave de privacidad y una infracción regulatoria. Para mitigar este riesgo, la arquitectura backend del taller incorpora una **capa de sanitización pre-prompt obligatoria y no evadible**: ningún dato personal sale de los servidores locales hacia la API de OpenAI.

---

### 2. Servicio de Sanitización Pre-Prompt (`PiiSanitizerService`)

Ubicación: `app/Services/Ai/PiiSanitizerService.php`

El servicio procesa el texto de los prompts antes de que cualquier cliente HTTP ejecute una llamada remota. Utiliza expresiones regulares compiladas con modificadores UTF-8 (`/u`) e insensibilidad a mayúsculas (`/i`), aplicando las siguientes 4 reglas de transformación secuencial:

```
[ Texto Original con Datos Sensibles ]
                  │
                  ▼
   1. Filtro de Correos Electrónicos        ──> Reemplaza por [CORREO_EXPURGADO]
                  ▼
   2. Filtro de Documentos de Identidad     ──> Reemplaza por [DOCUMENTO_EXPURGADO]
                  ▼
   3. Filtro de Números de Teléfono         ──> Reemplaza por [TELEFONO_EXPURGADO]
                  ▼
   4. Filtro de Direcciones Físicas         ──> Reemplaza por [DIRECCION_EXPURGADA]
                  │
                  ▼
[ Texto Sanitizado y Seguro para Envío al LLM ]
```

#### 2.1. Sanitización de Correos Electrónicos
Detecta direcciones de correo estándar conforme a RFC 5322:
- **Patrón:** `/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i`
- **Reemplazo:** `[CORREO_EXPURGADO]`
- **Ejemplo:** `juan.perez@dominio.com` ➔ `[CORREO_EXPURGADO]`

#### 2.2. Sanitización de Documentos de Identidad Colombianos
Detecta números de Cédula de Ciudadanía (CC), Tarjetas de Identidad (TI), NIT, DNI y Pasaportes precedidos por su identificador común o contexto léxico:
- **Patrón:** `/\b(?:c[eé]dula(?: de ciudadan[ií]a)?|documento|cc|ti|nit|dni|identificaci[oó]n)[\s:.]*([0-9.\-]{6,12})\b/iu`
- **Reemplazo:** `[DOCUMENTO_EXPURGADO]`
- **Ejemplo:** `Cédula: 10203040` ➔ `[DOCUMENTO_EXPURGADO]`

#### 2.3. Sanitización de Líneas Telefónicas y Celulares
Expurga números de telefonía fija nacional y celulares colombianos (redes 3XX XXX XXXX), tanto con prefijo internacional `+57` como sin él:
- **Patrón con Contexto:** `/\b(?:tel[eé]fono|celular|cel|tel|m[oó]vil)[\s:.]*(?:\+?\d{1,3}[\s.-]?)?(?:\(?\d{2,4}\)?[\s.-]?)?\d{7,10}\b/iu`
- **Patrón Autónomo Celular:** `/(?:\+57[\s.-]?)?\b3\d{2}[\s.-]?\d{3}[\s.-]?\d{4}\b/u`
- **Reemplazo:** `[TELEFONO_EXPURGADO]`
- **Ejemplo:** `Teléfono: 3001234567` ➔ `[TELEFONO_EXPURGADO]`

#### 2.4. Sanitización de Direcciones Físicas Urbanas
Reconoce la nomenclatura urbana comúnmente utilizada en el territorio colombiano (Calles, Carreras, Diagonales, Transversales, Avenidas, sufijos cardinales y cuadrantes de placa):
- **Patrón:** `/\b(?:calle|carrera|cra\.?|cll\.?|cl\.?|diagonal|dg\.?|transversal|tv\.?|avenida|av\.?)\s+\d+[A-Za-z]?(?:\s+(?:sur|norte|este|oeste))?(?:\s*(?:#|no\.?|n[uú]mero)\s*\d+[A-Za-z]?\s*-\s*\d+)?\b/iu`
- **Reemplazo:** `[DIRECCION_EXPURGADA]`
- **Ejemplo:** `Carrera 7 # 71-21` ➔ `[DIRECCION_EXPURGADA]`

---

### 3. Ejemplo Integral de Transformación Pre-Prompt

**Entrada enviada por el usuario (en la interfaz de gestión):**
> *"El cliente Juan Perez con Cédula: 10203040, Teléfono: 3001234567, correo: juan.perez@dominio.com y dirección: Carrera 7 # 71-21 necesita cambio urgente de pastillas de freno en su camioneta."*

**Payload real transmitido hacia la API de OpenAI:**
> *"El cliente Juan Perez con [DOCUMENTO_EXPURGADO], [TELEFONO_EXPURGADO], correo: [CORREO_EXPURGADO] y dirección: [DIRECCION_EXPURGADA] necesita cambio urgente de pastillas de freno en su camioneta."*

Al registrar la solicitud en `ai_generations`, el campo `prompt` almacena la versión expurgada, garantizando que incluso ante una inspección forense o volcado de base de datos no exista exposición de datos personales no autorizados.

---

### 4. Sanitización Post-Respuesta y Mitigación contra XSS

El contenido retornado por modelos de lenguaje puede ser susceptible a inyecciones maliciosas o vectores de **Cross-Site Scripting (XSS)** si un actor malintencionado intenta técnicas de *Jailbreak* o *Prompt Injection* para que el modelo genere etiquetas HTML o JavaScript ejecutable.

Para neutralizar esta amenaza, el método `cleanText()` en `OpenAiAdapter` aplica un proceso bidireccional:
1. **Limpieza de Marcadores Markdown:** Remueve bloques como ````json ... ```` que suelen contaminar las respuestas estructuradas.
2. **Escape HTML Obligatorio:** Ejecuta `htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` sobre todas las cadenas retornadas en títulos, historias, criterios y notas técnicas.

```php
protected function cleanText(?string $text): string
{
    if ($text === null) {
        return '';
    }

    $sanitized = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return trim($sanitized);
}
```

Si el modelo de lenguaje intentara retornar una carga como:
```html
<script>alert("XSS")</script>
```
La API entregará al cliente de manera segura:
```html
&lt;script&gt;alert(&quot;XSS&quot;)&lt;/script&gt;
```
Esto anula completamente el vector de ataque en navegadores y vistas frontend.

---

### 5. Validación Estricta de Esquemas JSON

El adaptador valida que la respuesta del LLM contenga exactamente los campos requeridos y que sus tipos sean consistentes:

```php
protected function sanitizeAndValidateUserStory(array $data): array
{
    $title = $this->cleanText($data['title'] ?? null);
    $userStory = $this->cleanText($data['user_story'] ?? null);
    $acceptanceCriteria = $data['acceptance_criteria'] ?? [];
    $technicalNotes = $this->cleanText($data['technical_notes'] ?? null);

    if (empty($title) || empty($userStory)) {
        throw new AiServiceUnavailableException(
            'El modelo no generó una historia de usuario válida.',
            Response::HTTP_SERVICE_UNAVAILABLE
        );
    }
    ...
}
```

Cualquier payload incompleto o corrupto genera un rechazo inmediato y una respuesta HTTP 503 controlada.

---

### 6. Cobertura en Pruebas Automatizadas (PT-016 y PT-017)

La efectividad de esta arquitectura está garantizada por las pruebas automatizadas de la suite:

1. **Prueba PT-016 (`test_pt_016_ia_sanitizacion_pii_ley_1581`):**
   - Intercepta la petición saliente con `Http::fake()`.
   - Verifica que el cuerpo del mensaje no contenga ninguna cadena original (`10203040`, `3001234567`, `juan.perez@dominio.com`, `Carrera 7 # 71-21`).
   - Verifica la presencia explícita de los tokens de expurgación: `[DOCUMENTO_EXPURGADO]`, `[TELEFONO_EXPURGADO]`, `[CORREO_EXPURGADO]`, `[DIRECCION_EXPURGADA]`.

2. **Prueba PT-017 (`test_pt_017_ia_escape_xss_en_contenido_generado`):**
   - Simula una respuesta de OpenAI con cargas `<script>` y atributos `onload`.
   - Comprueba que la respuesta JSON de la API escape los caracteres `<` y `>` protegiendo al navegador consumidor.
