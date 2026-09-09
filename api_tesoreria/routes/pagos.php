<?php
/**
 * Rutas de Gestión de Pagos y Cobros - Tesorería API
 */

switch ($accion) {
    case 'registrarPago':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }

        $pago = $data['pago'];
        $actividadId = (int)$pago['actividadId'];
        $usuarioId = (int)$pago['usuarioId'];
        $monto = (float)$pago['monto'];
        $metodoPago = $pago['metodoPago'] ?? 'Efectivo';
        $comprobante = $pago['comprobanteUrl'] ?? null;
        
        $montoMultaCalculada = 0.0;
        $stmtAct = $pdo->prepare("SELECT fecha_limite, multa_por_dia FROM DSI_salon_actividades WHERE id = ?");
        $stmtAct->execute([$actividadId]);
        $act = $stmtAct->fetch();
        if ($act && $act['fecha_limite'] && $act['multa_por_dia'] > 0) {
            $fechaLimite = new DateTime($act['fecha_limite']);
            $hoy = new DateTime();
            if ($hoy > $fechaLimite) {
                $diasRetraso = $fechaLimite->diff($hoy)->days;
                if ($diasRetraso > 0) {
                    $montoMultaCalculada = $diasRetraso * (float)$act['multa_por_dia'];
                }
            }
        }

        $stmtIns = $pdo->prepare("
            INSERT INTO DSI_salon_pagos (grupo_id, usuario_id, actividad_id, monto, monto_multa, metodo_pago, comprobante_url, admin_id, confirmado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");
        $exito = $stmtIns->execute([$grupoId, $usuarioId, $actividadId, $monto, $montoMultaCalculada, $metodoPago, $comprobante, $adminId]);
        $pagoIdInsertado = $pdo->lastInsertId();

        if ($exito) {
            // Obtener el nombre del alumno, de la actividad y del cajero para enviar al webhook y auditoría
            $stmtInfo = $pdo->prepare("
                SELECT 
                    (SELECT nombre FROM DSI_salon_usuarios WHERE id = ?) as alumno_nombre, 
                    (SELECT titulo FROM DSI_salon_actividades WHERE id = ?) as actividad_titulo,
                    (SELECT nombre FROM DSI_salon_usuarios WHERE id = ?) as admin_nombre
            ");
            $stmtInfo->execute([$usuarioId, $actividadId, $adminId]);
            $info = $stmtInfo->fetch();
            $alumnoNombre = $info ? $info['alumno_nombre'] : "ID: $usuarioId";
            $actividadTitulo = $info ? $info['actividad_titulo'] : "Actividad ID: $actividadId";
            $adminNombre = $info ? $info['admin_nombre'] : "Admin ID: $adminId";

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Registrar Pago', ?, '{$dispositivoGlobal}', NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Cobro de S/ $monto a $alumnoNombre ($actividadTitulo)"]);
            
            // Enviar datos de sincronización al webhook (enviamos ambos formatos de llaves para compatibilidad 100%)
            sincronizarConGoogleSheets('PAGO_NUEVO', [
                'id' => $pagoIdInsertado,
                'pago_id' => $pagoIdInsertado,
                'usuario_id' => $usuarioId,
                'alumno' => $alumnoNombre,
                'alumno_nombre' => $alumnoNombre,
                'actividad_id' => $actividadId,
                'actividad' => $actividadTitulo,
                'actividad_titulo' => $actividadTitulo,
                'monto' => $monto,
                'monto_multa' => $montoMultaCalculada,
                'metodo_pago' => $metodoPago,
                'comprobante_url' => $comprobante,
                'recaudador' => $adminNombre,
                'registrado_por' => $adminId,
                'registrado_por_nombre' => $adminNombre,
                'fecha_pago' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['ok' => true, 'msj' => 'Pago guardado', 'pagoId' => $pagoIdInsertado, 'montoAsignado' => $monto, 'esMultaCero' => ($montoMultaCalculada == 0)]);
        } else {
            echo json_encode(['ok' => false, 'msj' => 'Error al guardar en base de datos.']);
        }
        break;

    case 'editarPago':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $pagoId = (int)$data['pagoId'];
        $nuevoMonto = (float)$data['nuevoMonto'];

        // Obtener info del pago para auditoría
        $stmtInfo = $pdo->prepare("
            SELECT u.nombre as alumno_nombre, a.titulo as actividad_titulo
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.id = ?
        ");
        $stmtInfo->execute([$pagoId]);
        $info = $stmtInfo->fetch();
        $alumnoNombre = $info ? $info['alumno_nombre'] : "Desconocido";
        $actividadTitulo = $info ? $info['actividad_titulo'] : "Actividad Desconocida";

        $stmt = $pdo->prepare("UPDATE DSI_salon_pagos SET monto = ? WHERE id = ?");
        if ($stmt->execute([$nuevoMonto, $pagoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, accion, detalle, dispositivo, fecha) VALUES (?, 'Editar Pago', ?, '{$dispositivoGlobal}', NOW())");
            $stmtAud->execute([$adminId, "Cambió monto a S/ $nuevoMonto del pago de $alumnoNombre ($actividadTitulo)"]);

            // Webhook Sync
            sincronizarConGoogleSheets('PAGO_EDITADO', [
                'id' => $pagoId,
                'pago_id' => $pagoId,
                'monto' => $nuevoMonto
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'eliminarPago':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
             echo json_encode(['ok' => false, 'msj' => 'Seguridad bloqueada']); exit;
        }
        $pagoId = (int)$data['pagoId'];
        
        // Obtener info completa del pago antes de eliminar para auditoría
        $stmtUser = $pdo->prepare("
            SELECT p.usuario_id, p.monto, u.nombre as alumno_nombre, a.titulo as actividad_titulo
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.id = ?
        ");
        $stmtUser->execute([$pagoId]);
        $pago = $stmtUser->fetch();
        $alumnoNombre = $pago ? $pago['alumno_nombre'] : "Desconocido";
        $actividadTitulo = $pago ? $pago['actividad_titulo'] : "Actividad Desconocida";
        $monto = $pago ? $pago['monto'] : "0.00";
        
        $stmt = $pdo->prepare("DELETE FROM DSI_salon_pagos WHERE id = ?");
        if ($stmt->execute([$pagoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, accion, detalle, dispositivo, fecha) VALUES (?, 'Eliminar Pago', ?, '{$dispositivoGlobal}', NOW())");
            $stmtAud->execute([$adminId, "Anuló pago de S/ $monto de $alumnoNombre ($actividadTitulo)"]);

            if ($pago) {
                sincronizarConGoogleSheets('PAGO_ELIMINADO', [
                    'id' => $pagoId,
                    'pago_id' => $pagoId,
                    'usuario_id' => $pago['usuario_id'],
                    'monto' => $pago['monto']
                ]);
            }

            echo json_encode(['ok' => true, 'usuarioId' => $pago['usuario_id'], 'monto' => $pago['monto']]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'obtenerDatosFinanzasUsuario':
        $usuarioId = isset($data['usuarioId']) ? (int)$data['usuarioId'] : 0;
        $stmtCosto = $pdo->prepare("
            SELECT 
                (
                    (SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                     WHERE act.estado = 1 
                     AND NOT EXISTS (
                         SELECT 1 FROM DSI_salon_exoneraciones ex 
                         WHERE ex.usuario_id = :uid1 AND ex.actividad_id = act.id
                     )) + 
                    (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = :uid2 AND estado = 'falto')
                ) as total
        ");
        $stmtCosto->execute([':uid1' => $usuarioId, ':uid2' => $usuarioId]);
        $totalCosto = (float)$stmtCosto->fetch()['total'];
        
        $stmtPagado = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE usuario_id = :uid AND confirmado = 1");
        $stmtPagado->execute([':uid' => $usuarioId]);
        $totalPagado = (float)$stmtPagado->fetch()['total'];
        
        $deudaTotal = $totalCosto - $totalPagado;
        if ($deudaTotal < 0) $deudaTotal = 0;
        
        $stmtHist = $pdo->prepare("
            SELECT p.id, a.titulo as actividad, p.monto, p.fecha_pago 
            FROM DSI_salon_pagos p
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.usuario_id = :uid AND p.confirmado = 1
            ORDER BY p.fecha_pago DESC
        ");
        $stmtHist->execute([':uid' => $usuarioId]);
        $historial = $stmtHist->fetchAll();
        foreach ($historial as &$h) { $h['monto'] = (float)$h['h']['monto'] ?? (float)$h['monto']; }
        
        echo json_encode([ 'ok' => true, 'deudaTotal' => $deudaTotal, 'totalPagado' => $totalPagado, 'misPagos' => $historial ]);
        break;
 
    case 'obtenerDetallePagosPorActividad':
        $usuarioId = isset($data['usuarioId']) ? (int)$data['usuarioId'] : 0;
        $stmt = $pdo->prepare("
            SELECT a.id as actividad_id, a.titulo, a.costo, p.id as pago_id, p.monto, p.monto_multa, p.fecha_pago, p.metodo_pago, p.comprobante_url,
                   (SELECT COUNT(1) FROM DSI_salon_exoneraciones WHERE usuario_id = :uid1 AND actividad_id = a.id) as exonerado
            FROM DSI_salon_actividades a
            LEFT JOIN DSI_salon_pagos p ON a.id = p.actividad_id AND p.usuario_id = :uid2 AND p.confirmado = 1
            ORDER BY a.fecha_creacion DESC, p.fecha_pago DESC
        ");
        $stmt->execute([':uid1' => $usuarioId, ':uid2' => $usuarioId]);
        $resultados = $stmt->fetchAll();
        foreach ($resultados as &$r) {
            if ($r['costo'] !== null) $r['costo'] = (float)$r['costo'];
            if ($r['monto'] !== null) $r['monto'] = (float)$r['monto'];
            if ($r['monto_multa'] !== null) $r['monto_multa'] = (float)$r['monto_multa'];
            $r['exonerado'] = isset($r['exonerado']) ? (int)$r['exonerado'] : 0;
        }
        echo json_encode(['ok' => true, 'datos' => $resultados]);
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Pagos: '$accion'"]);
        break;
}
