<?php
/**
 * Rutas de Mantenimiento, Auditoría y Sistema - Tesorería API (Aislado por grupo_id)
 */

switch ($accion) {
    case 'ping':
        echo json_encode(['ok' => true, 'msj' => 'Pong! Enlace seguro Multi-Salón a base de datos de Tesorería.']);
        break;

    case 'debug_schema':
        if (!$esPlatformOwner) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo disponible para el administrador de la plataforma.']);
            exit;
        }
        $tables = ['DSI_grupos', 'DSI_usuario_grupos', 'DSI_salon_gastos', 'DSI_salon_ingresos_extra', 'DSI_salon_actividades', 'DSI_salon_pagos'];
        $res = [];
        foreach ($tables as $t) {
            $stmt = $pdo->query("DESCRIBE $t");
            $res[$t] = $stmt->fetchAll();
        }
        echo json_encode(['ok' => true, 'schema' => $res]);
        break;

    case 'verificar_estado_usuarios':
        // Restringido estrictamente al dueño de la plataforma (no accesible por usuarios/salones)
        if (!$esPlatformOwner) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Acceso denegado.']);
            exit;
        }
        $stmtCount = $pdo->query("SELECT COUNT(*) as total FROM DSI_salon_usuarios");
        $total = $stmtCount->fetch()['total'];

        $stmtUltimos = $pdo->query("SELECT id, nombre, email, celular FROM DSI_salon_usuarios ORDER BY id DESC LIMIT 15");
        $ultimos = $stmtUltimos->fetchAll();

        echo json_encode([
            'ok' => true,
            'total_usuarios' => $total,
            'ultimos_registros' => $ultimos
        ]);
        break;

    case 'registrarAccion':
        $stmt = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, ?, ?, ?, NOW())");
        $out = $stmt->execute([$adminId, $grupoId, $data['accionLog'] ?? 'Acción', $data['detalle'] ?? '', $dispositivoGlobal]);
        echo json_encode(['ok' => $out]);
        break;

    case 'obtenerLogsAuditoria':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT a.id, u.nombre as admin_nombre, COALESCE(ug.rol, 'Miembro') as rol, a.accion, a.detalle, a.dispositivo, a.fecha
            FROM DSI_salon_auditoria a
            JOIN DSI_salon_usuarios u ON a.admin_id = u.id
            LEFT JOIN DSI_usuario_grupos ug ON ug.usuario_id = a.admin_id AND ug.grupo_id = a.grupo_id
            WHERE a.grupo_id = ?
            ORDER BY a.fecha DESC LIMIT 100
        ");
        $stmt->execute([$grupoId]);
        echo json_encode(['ok' => true, 'datos' => $stmt->fetchAll()]);
        break;

    case 'vaciarAuditoria':
        if ($adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo el SuperAdmin del salón puede realizar esta acción.']);
            exit;
        }
        $stmtDel = $pdo->prepare("DELETE FROM DSI_salon_auditoria WHERE grupo_id = ?");
        $stmtDel->execute([$grupoId]);

        $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Vaciar Auditoría', 'Se eliminó historial del salón', ?, NOW())");
        $stmtAud->execute([$adminId, $grupoId, $dispositivoGlobal]);
        echo json_encode(['ok' => true, 'msj' => 'Historial del salón vaciado correctamente.']);
        break;

    case 'obtenerResumenCaja':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $fecha = $data['fecha'];
        $stmt = $pdo->prepare("
            SELECT u.nombre as admin_nombre, a.detalle
            FROM DSI_salon_auditoria a
            JOIN DSI_salon_usuarios u ON a.admin_id = u.id
            WHERE a.grupo_id = ? AND a.accion = 'Registrar Pago' AND a.fecha BETWEEN ? AND ?
        ");
        $stmt->execute([$grupoId, $fecha . ' 00:00:00', $fecha . ' 23:59:59']);
        echo json_encode(['ok' => true, 'datos' => $stmt->fetchAll()]);
        break;

    case 'obtenerIdAdminActual':
        $uid = $verifiedFirebaseUid ?: trim((string)($data['uid'] ?? ''));
        if (empty($uid)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'El uid es obligatorio.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id FROM DSI_salon_usuarios WHERE uid = ? LIMIT 1");
        $stmt->execute([$uid]);
        $row = $stmt->fetch();

        if ($row) {
            echo json_encode(['ok' => true, 'id' => (int)$row['id']]);
        } else {
            echo json_encode(['ok' => false, 'msj' => 'Usuario no encontrado.']);
        }
        break;

    case 'sincronizarTodoGoogleSheets':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado.']);
            exit;
        }

        $webhookUrl = obtenerWebhookGrupo($pdo, $grupoId);
        if (empty($webhookUrl)) {
            echo json_encode(['ok' => false, 'msj' => 'Este salón no tiene una URL de Google Sheets configurada aún.']);
            exit;
        }

        $resSync = triggerFullSheetsSync($pdo, $grupoId);

        if ($resSync) {
            echo json_encode(['ok' => true, 'msj' => 'Sincronización masiva con Google Sheets completada exitosamente.']);
        } else {
            echo json_encode(['ok' => false, 'msj' => 'Error al conectar con el Webhook de Google Sheets.']);
        }
        break;

    case 'obtenerControlVersion':
        echo json_encode([
            'ok' => true,
            'version_actual' => '1.1.0',
            'version_minima' => '1.1.0',
            'url_play_store' => 'https://play.google.com/store/apps/details?id=pe.insoft.tesoreria.dsi',
            'mensaje_opcional' => 'Nueva versión disponible en Google Play Store con soporte multi-salón y mayor seguridad.',
            'mensaje_obligatorio' => 'Actualización obligatoria requerida para poder seguir utilizando la aplicación de forma segura.'
        ]);
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Mantenimiento: '$accion'"]);
        break;
}
