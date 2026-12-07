<?php
/**
 * Middleware de Seguridad - DSI Tesorería API (Multi-Tenant)
 * 1. Valida la API_SECRET_KEY provista en Authorization: Bearer <key>.
 * 2. Valida criptográficamente el Firebase ID Token (RS256) cuando se envía en X-Firebase-Token.
 */

function obtenerCabecerasHttpNormalizadas() {
    $headers = [];
    if (function_exists('apache_request_headers')) {
        foreach (apache_request_headers() as $key => $value) {
            $headers[strtolower($key)] = $value;
        }
    }
    foreach ($_SERVER as $key => $value) {
        if (substr($key, 0, 5) === 'HTTP_') {
            $header = strtolower(str_replace('_', '-', substr($key, 5)));
            if (!isset($headers[$header])) {
                $headers[$header] = $value;
            }
        }
    }
    if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) && empty($headers['authorization'])) {
        $headers['authorization'] = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    return $headers;
}

function verificarSeguridadAPI() {
    $secretKey = getenv('API_SECRET_KEY') ?: ($_ENV['API_SECRET_KEY'] ?? '');
    $headers = obtenerCabecerasHttpNormalizadas();
    $authHeader = $headers['authorization'] ?? '';

    if (empty($secretKey) || !hash_equals("Bearer " . $secretKey, $authHeader)) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'msj' => 'Acceso denegado. Tesorería API Key inválida o no configurada en las cabeceras de la petición.'
        ]);
        exit;
    }
}

function base64UrlDecode($input) {
    $remainder = strlen($input) % 4;
    if ($remainder) {
        $input .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($input, '-_', '+/'));
}

function obtenerCertificadosFirebase($forzarRecarga = false) {
    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'insoft_firebase_x509_certs.json';
    $ttl = 3600; // 1 hora

    if (!$forzarRecarga && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $raw = @file_get_contents($cacheFile);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded) && !empty($decoded)) {
            return $decoded;
        }
    }

    $url = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 && !empty($resp)) {
        $certs = json_decode($resp, true);
        if (is_array($certs) && !empty($certs)) {
            @file_put_contents($cacheFile, $resp);
            return $certs;
        }
    }

    // Fallback a caché expirado si Google no responde temporalmente
    if (file_exists($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return null;
}

/**
 * Verifica el JWT enviado en X-Firebase-Token.
 * Retorna:
 *  - null si no se envió cabecera X-Firebase-Token
 *  - ['ok' => true, 'uid' => string, 'email' => string] si el token es auténtico
 *  - Detiene la petición con HTTP 401 si se envió un token inválido o expirado.
 */
function verificarFirebaseIdToken() {
    $headers = obtenerCabecerasHttpNormalizadas();
    $token = trim($headers['x-firebase-token'] ?? '');

    if (empty($token)) {
        return null;
    }

    $partes = explode('.', $token);
    if (count($partes) !== 3) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Token de sesión malformado.']);
        exit;
    }

    [$headerB64, $payloadB64, $signatureB64] = $partes;
    $header = json_decode(base64UrlDecode($headerB64), true);
    $payload = json_decode(base64UrlDecode($payloadB64), true);
    $signature = base64UrlDecode($signatureB64);

    if (!is_array($header) || !is_array($payload) || empty($signature)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Token de sesión inválido.']);
        exit;
    }

    $projectId = getenv('FIREBASE_PROJECT_ID') ?: ($_ENV['FIREBASE_PROJECT_ID'] ?? 'insoft-tesoreria');
    $expectedIss = 'https://securetoken.google.com/' . $projectId;
    $ahora = time();

    if (
        ($header['alg'] ?? '') !== 'RS256' ||
        empty($header['kid']) ||
        ($payload['aud'] ?? '') !== $projectId ||
        ($payload['iss'] ?? '') !== $expectedIss ||
        empty($payload['sub']) ||
        !is_string($payload['sub']) ||
        (int)($payload['exp'] ?? 0) < ($ahora - 60)
    ) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Sesión expirada o no válida. Vuelve a iniciar sesión.']);
        exit;
    }

    if (!function_exists('openssl_verify')) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'msj' => 'OpenSSL no disponible en el servidor para validar la sesión.']);
        exit;
    }

    $kid = $header['kid'];
    $certs = obtenerCertificadosFirebase(false);
    if (!is_array($certs) || !isset($certs[$kid])) {
        $certs = obtenerCertificadosFirebase(true);
    }

    if (!is_array($certs) || !isset($certs[$kid])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'No se pudo verificar la firma de la sesión.']);
        exit;
    }

    $pubKey = openssl_pkey_get_public($certs[$kid]);
    if (!$pubKey) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Certificado de sesión inválido.']);
        exit;
    }

    $dataSigned = $headerB64 . '.' . $payloadB64;
    $verified = openssl_verify($dataSigned, $signature, $pubKey, OPENSSL_ALGO_SHA256);

    if ($verified !== 1) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Firma de token inválida. Acceso denegado.']);
        exit;
    }

    return [
        'ok' => true,
        'uid' => $payload['sub'],
        'email' => $payload['email'] ?? ''
    ];
}

/**
 * Protección anti-SSRF: permite exclusivamente Webhooks oficiales de Google Apps Script.
 */
function validarUrlGoogleSheets($url) {
    $url = trim((string)$url);
    if ($url === '') {
        return true;
    }
    return preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec(\?[^\s]*)?$#', $url) === 1;
}

/**
 * Permite únicamente dominios seguros de Google Apps Script en redirecciones HTTP.
 */
function validarUrlRedireccionGoogle($url) {
    $url = trim((string)$url);
    return preg_match('#^https://(script\.google\.com|script\.googleusercontent\.com)/#', $url) === 1;
}

/**
 * Rate Limiter ligero basado en ventana deslizante en directorio temporal del servidor.
 * Protege contra fuerza bruta de códigos de invitación y spam de archivos.
 */
function verificarRateLimit($clave, $maxIntentos = 15, $ventanaSegundos = 600) {
    $archivo = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'insoft_rl_' . hash('sha256', (string)$clave) . '.json';
    $ahora = time();
    $fh = @fopen($archivo, 'c+');
    if (!$fh) {
        return; // No bloquear si el filesystem temporal no es escribible
    }
    if (flock($fh, LOCK_EX)) {
        $contenido = stream_get_contents($fh);
        $marcas = $contenido ? json_decode($contenido, true) : [];
        if (!is_array($marcas)) {
            $marcas = [];
        }
        // Conservar solo intentos dentro de la ventana actual
        $marcas = array_values(array_filter($marcas, function($ts) use ($ahora, $ventanaSegundos) {
            return is_int($ts) && ($ahora - $ts) < $ventanaSegundos;
        }));

        if (count($marcas) >= $maxIntentos) {
            flock($fh, LOCK_UN);
            fclose($fh);
            http_response_code(429);
            echo json_encode([
                'ok' => false,
                'msj' => 'Demasiados intentos en poco tiempo. Espera unos minutos antes de volver a intentar.'
            ]);
            exit;
        }

        $marcas[] = $ahora;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($marcas));
        fflush($fh);
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}
