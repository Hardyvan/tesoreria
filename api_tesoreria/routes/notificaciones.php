<?php
/**
 * Rutas de Notificaciones Push FCM HTTP v1 (Firmado Seguro en Servidor)
 * Reemplaza el envío desde el cliente para que firebase_admin.json nunca viva en el APK.
 */

function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function obtenerAccessTokenFcmServidor($serviceAccountPath) {
    $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'insoft_fcm_access_token.json';
    $ahora = time();

    if (file_exists($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['access_token']) && (int)($cached['expires_at'] ?? 0) > ($ahora + 120)) {
            return $cached['access_token'];
        }
    }

    if (!file_exists($serviceAccountPath)) {
        error_log('[InSOFT FCM] No se encontró firebase_admin.json en el servidor.');
        return null;
    }

    $sa = json_decode((string)file_get_contents($serviceAccountPath), true);
    if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
        error_log('[InSOFT FCM] firebase_admin.json malformado.');
        return null;
    }

    $header = base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = base64UrlEncode(json_encode([
        'iss' => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $ahora,
        'exp' => $ahora + 3600,
    ]));

    $signature = '';
    $signedOk = openssl_sign("$header.$claims", $signature, $sa['private_key'], OPENSSL_ALGO_SHA256);
    if (!$signedOk) {
        error_log('[InSOFT FCM] Falló openssl_sign al generar JWT OAuth2.');
        return null;
    }

    $jwt = "$header.$claims." . base64UrlEncode($signature);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $jwt,
    ]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || empty($resp)) {
        error_log("[InSOFT FCM] Error OAuth2 ($httpCode): $resp");
        return null;
    }

    $tokenData = json_decode($resp, true);
    if (empty($tokenData['access_token'])) {
        return null;
    }

    @file_put_contents($cacheFile, json_encode([
        'access_token' => $tokenData['access_token'],
        'expires_at' => $ahora + (int)($tokenData['expires_in'] ?? 3000),
    ]));

    return $tokenData['access_token'];
}

switch ($accion) {
    case 'enviarNotificacionSalon':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo los administradores del salón pueden enviar notificaciones.']);
            exit;
        }

        verificarRateLimit('fcm_salon_' . $grupoId, 30, 600);

        $titulo = trim(strip_tags((string)($data['titulo'] ?? '')));
        $cuerpo = trim(strip_tags((string)($data['cuerpo'] ?? '')));

        if ($titulo === '' || $cuerpo === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'Título y cuerpo son obligatorios.']);
            exit;
        }

        $titulo = mb_substr($titulo, 0, 120);
        $cuerpo = mb_substr($cuerpo, 0, 400);

        $saPath = getenv('FIREBASE_SERVICE_ACCOUNT_PATH') ?: (__DIR__ . '/../firebase_admin.json');
        $accessToken = obtenerAccessTokenFcmServidor($saPath);
        if (!$accessToken) {
            echo json_encode(['ok' => false, 'msj' => 'Servicio de notificaciones no configurado en el servidor.']);
            exit;
        }

        $projectId = getenv('FIREBASE_PROJECT_ID') ?: ($_ENV['FIREBASE_PROJECT_ID'] ?? 'insoft-tesoreria');
        // El servidor impone estrictamente el topic del salón activo (imposible notificar a otros colegios)
        $topicSalon = 'salon_' . (int)$grupoId;

        $payloadFcm = [
            'message' => [
                'topic' => $topicSalon,
                'notification' => [
                    'title' => $titulo,
                    'body' => $cuerpo,
                ],
                'data' => [
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    'grupo_id' => (string)$grupoId,
                    'status' => 'done',
                ],
            ],
        ];

        $ch = curl_init("https://fcm.googleapis.com/v1/projects/$projectId/messages:send");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payloadFcm));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $accessToken,
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200) {
            echo json_encode(['ok' => true, 'topic' => $topicSalon]);
        } else {
            error_log("[InSOFT FCM] Error enviando push ($httpCode): $resp");
            echo json_encode(['ok' => false, 'msj' => 'No se pudo enviar la notificación push.']);
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Acción desconocida en Notificaciones: '$accion'"]);
        break;
}
