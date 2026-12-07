<?php
/**
 * Rutas de Gestión de Pagos y Cobros - Tesorería API (Aislado por grupo_id)
 */

switch ($accion) {
    case 'registrarPago':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }

        $pago = $data['pago'] ?? [];
        $actividadId = (int)($pago['actividadId'] ?? 0);
        $usuarioId = (int)($pago['usuarioId'] ?? 0);
        $monto = (float)($pago['monto'] ?? 0);
        $metodoPago = $pago['metodoPago'] ?? 'Efectivo';
        $comprobante = $pago['comprobanteUrl'] ?? null;

        // Validar aislamiento: tanto la actividad como el alumno/padre deben pertenecer a este salón
        if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $actividadId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'La actividad no pertenece a este salón.']);
            exit;
        }
        if (!esMiembroActivoGrupo($pdo, $usuarioId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El integrante seleccionado no pertenece a este salón.']);
            exit;
        }

        $montoMultaCalculada = 0.0;
        $stmtAct = $pdo->prepare("SELECT fecha_limite, multa_por_dia FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
        $stmtAct->execute([$actividadId, $grupoId]);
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
            $stmtInfo = $pdo->prepare("
                SELECT 
                    (SELECT nombre FROM DSI_salon_usuarios WHERE id = ?) as alumno_nombre, 
                    (SELECT titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?) as actividad_titulo,
                    (SELECT nombre FROM DSI_salon_usuarios WHERE id = ?) as admin_nombre
            ");
            $stmtInfo->execute([$usuarioId, $actividadId, $grupoId, $adminId]);
            $info = $stmtInfo->fetch();
            $alumnoNombre = $info ? $info['alumno_nombre'] : "ID: $usuarioId";
            $actividadTitulo = $info ? $info['actividad_titulo'] : "Actividad ID: $actividadId";
            $adminNombre = $info ? $info['admin_nombre'] : "Admin ID: $adminId";

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Registrar Pago', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Cobro de S/ $monto a $alumnoNombre ($actividadTitulo)", $dispositivoGlobal]);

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
        $pagoId = (int)($data['pagoId'] ?? 0);
        $nuevoMonto = (float)($data['nuevoMonto'] ?? 0);

        $stmtInfo = $pdo->prepare("
            SELECT u.nombre as alumno_nombre, a.titulo as actividad_titulo
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.id = ? AND p.grupo_id = ?
        ");
        $stmtInfo->execute([$pagoId, $grupoId]);
        $info = $stmtInfo->fetch();
        if (!$info) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Pago no encontrado en este salón.']);
            exit;
        }

        $alumnoNombre = $info['alumno_nombre'];
        $actividadTitulo = $info['actividad_titulo'];

        $stmt = $pdo->prepare("UPDATE DSI_salon_pagos SET monto = ? WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$nuevoMonto, $pagoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Editar Pago', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Cambió monto a S/ $nuevoMonto del pago de $alumnoNombre ($actividadTitulo)", $dispositivoGlobal]);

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
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Seguridad bloqueada']);
            exit;
        }
        $pagoId = (int)($data['pagoId'] ?? 0);

        $stmtUser = $pdo->prepare("
            SELECT p.usuario_id, p.monto, u.nombre as alumno_nombre, a.titulo as actividad_titulo
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.id = ? AND p.grupo_id = ?
        ");
        $stmtUser->execute([$pagoId, $grupoId]);
        $pago = $stmtUser->fetch();
        if (!$pago) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Pago no encontrado en este salón.']);
            exit;
        }

        $alumnoNombre = $pago['alumno_nombre'];
        $actividadTitulo = $pago['actividad_titulo'];
        $monto = $pago['monto'];

        $stmt = $pdo->prepare("DELETE FROM DSI_salon_pagos WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$pagoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Eliminar Pago', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Anuló pago de S/ $monto de $alumnoNombre ($actividadTitulo)", $dispositivoGlobal]);

            sincronizarConGoogleSheets('PAGO_ELIMINADO', [
                'id' => $pagoId,
                'pago_id' => $pagoId,
                'usuario_id' => $pago['usuario_id'],
                'monto' => $pago['monto']
            ]);

            echo json_encode(['ok' => true, 'usuarioId' => $pago['usuario_id'], 'monto' => $pago['monto']]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'obtenerDatosFinanzasUsuario':
        $usuarioId = isset($data['usuarioId']) ? (int)$data['usuarioId'] : $authUserId;
        if (!esMiembroGrupoCualquierEstado($pdo, $usuarioId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario consultado no pertenece a este salón.']);
            exit;
        }

        $stmtCosto = $pdo->prepare("
            SELECT 
                (
                    (SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                     WHERE act.estado = 1 AND act.grupo_id = :g1
                     AND NOT EXISTS (
                         SELECT 1 FROM DSI_salon_exoneraciones ex 
                         WHERE ex.usuario_id = :uid1 AND ex.actividad_id = act.id AND ex.grupo_id = :g2
                     )) + 
                    (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = :uid2 AND grupo_id = :g3 AND estado = 'falto')
                ) as total
        ");
        $stmtCosto->execute([':uid1' => $usuarioId, ':uid2' => $usuarioId, ':g1' => $grupoId, ':g2' => $grupoId, ':g3' => $grupoId]);
        $totalCosto = (float)$stmtCosto->fetch()['total'];

        $stmtPagado = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE usuario_id = :uid AND grupo_id = :g AND confirmado = 1");
        $stmtPagado->execute([':uid' => $usuarioId, ':g' => $grupoId]);
        $totalPagado = (float)$stmtPagado->fetch()['total'];

        $deudaTotal = max(0.0, $totalCosto - $totalPagado);

        $stmtHist = $pdo->prepare("
            SELECT p.id, a.titulo as actividad, p.monto, p.fecha_pago 
            FROM DSI_salon_pagos p
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            WHERE p.usuario_id = :uid AND p.grupo_id = :g AND p.confirmado = 1
            ORDER BY p.fecha_pago DESC
        ");
        $stmtHist->execute([':uid' => $usuarioId, ':g' => $grupoId]);
        $historial = $stmtHist->fetchAll();
        foreach ($historial as &$h) {
            $h['monto'] = (float)$h['monto'];
        }

        echo json_encode(['ok' => true, 'deudaTotal' => $deudaTotal, 'totalPagado' => $totalPagado, 'misPagos' => $historial]);
        break;

    case 'obtenerDetallePagosPorActividad':
        $usuarioId = isset($data['usuarioId']) ? (int)$data['usuarioId'] : $authUserId;
        if (!esMiembroGrupoCualquierEstado($pdo, $usuarioId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario consultado no pertenece a este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT a.id as actividad_id, a.titulo, a.costo, p.id as pago_id, p.monto, p.monto_multa, p.fecha_pago, p.metodo_pago, p.comprobante_url,
                   (SELECT COUNT(1) FROM DSI_salon_exoneraciones WHERE usuario_id = :uid1 AND actividad_id = a.id AND grupo_id = :g1) as exonerado
            FROM DSI_salon_actividades a
            LEFT JOIN DSI_salon_pagos p ON a.id = p.actividad_id AND p.usuario_id = :uid2 AND p.grupo_id = :g2 AND p.confirmado = 1
            WHERE a.grupo_id = :g3
            ORDER BY a.fecha_creacion DESC, p.fecha_pago DESC
        ");
        $stmt->execute([':uid1' => $usuarioId, ':uid2' => $usuarioId, ':g1' => $grupoId, ':g2' => $grupoId, ':g3' => $grupoId]);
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
