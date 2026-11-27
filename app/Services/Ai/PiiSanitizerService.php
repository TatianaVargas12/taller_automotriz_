<?php

declare(strict_types=1);

namespace App\Services\Ai;

class PiiSanitizerService
{
    /**
     * Expurgar información de identificación personal (PII) bajo la Ley 1581 de 2012
     * (Cédulas, teléfonos, correos electrónicos y direcciones físicas).
     */
    public function sanitize(string $text): string
    {
        // 1. Sanitizar correos electrónicos
        $emailPattern = '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/i';
        $text = preg_replace($emailPattern, '[CORREO_EXPURGADO]', $text) ?? $text;

        // 2. Sanitizar documentos de identidad (cédulas de ciudadanía, DNI, NIT con su prefijo)
        $docPattern = '/\b(?:c[eé]dula(?: de ciudadan[ií]a)?|documento|cc|ti|nit|dni|identificaci[oó]n)[\s:.]*([0-9.\-]{6,12})\b/iu';
        $text = preg_replace($docPattern, '[DOCUMENTO_EXPURGADO]', $text) ?? $text;

        // 3. Sanitizar teléfonos (formatos internacionales +XX, celulares colombianos 3XX, fijos y prefijos Tel/Cel)
        $phonePattern = '/\b(?:tel[eé]fono|celular|cel|tel|m[oó]vil)[\s:.]*(?:\+?\d{1,3}[\s.-]?)?(?:\(?\d{2,4}\)?[\s.-]?)?\d{7,10}\b/iu';
        $text = preg_replace($phonePattern, '[TELEFONO_EXPURGADO]', $text) ?? $text;

        // Celulares o teléfonos independientes
        $generalPhone = '/(?:\+57[\s.-]?)?\b3\d{2}[\s.-]?\d{3}[\s.-]?\d{4}\b/u';
        $text = preg_replace($generalPhone, '[TELEFONO_EXPURGADO]', $text) ?? $text;

        // 4. Sanitizar direcciones físicas colombianas (Calle, Carrera, Transversal, Diagonal, Avenida)
        $addressPattern = '/\b(?:calle|carrera|cra\.?|cll\.?|cl\.?|diagonal|dg\.?|transversal|tv\.?|avenida|av\.?)\s+\d+[A-Za-z]?(?:\s+(?:sur|norte|este|oeste))?(?:\s*(?:#|no\.?|n[uú]mero)\s*\d+[A-Za-z]?\s*-\s*\d+)?\b/iu';
        $text = preg_replace($addressPattern, '[DIRECCION_EXPURGADA]', $text) ?? $text;

        return trim($text);
    }
}
