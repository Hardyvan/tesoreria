<?php
/**
 * Rutas de Gestión de Actividades - Tesorería API (Aislado por grupo_id)
 */

switch ($accion) {
    case 'listarActividades':
        $stmt = $pdo->prepare("SELECT * FROM DSI_salon_actividades WHERE grupo_id = ? ORDER BY fecha_creacion DESC");
        $stmt->execute([$grupoId]);
        $res = $stmt->fetchAll();
        foreach ($res as &$r) {
            $r['id'] = (int)$r['id'];
            $r['costo'] = (float)$r['costo'];
            $r['multa_por_dia'] = (float)$r['multa_por_dia'];
            $r['estado'] = (int)$r['estado'];
        }
        echo json_encode(['ok' => true, 'datos' => $res]);
        break;

    case 'crearActividad':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $stmt = $pdo->prepare("
            INSERT INTO DSI_salon_actividades (grupo_id, titulo, costo, fecha_creacion, fecha_limite, multa_por_dia, requiere_asistencia, multa_inasistencia)
            VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)
        ");
        if ($stmt->execute([
            $grupoId,
            $data['titulo'],
            (float)$data['costo'],
            $data['fechaLimite'] ?? null,
            (float)($data['multaPorDia'] ?? 0),
            isset($data['requiereAsistencia']) && $data['requiereAsistencia'] ? 1 : 0,
            (float)($data['multaInasistencia'] ?? 0)
        ])) {
            $lastId = (int)$pdo->lastInsertId();
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Crear Actividad', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Actividad: {$data['titulo']}, Costo: {$data['costo']}", $dispositivoGlobal]);

            triggerFullSheetsSync($pdo, $grupoId);

            echo json_encode(['ok' => true, 'id' => $lastId]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'editarActividad':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $actId = (int)($data['id'] ?? 0);
        if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $actId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Actividad no encontrada en este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("
            UPDATE DSI_salon_actividades
            SET titulo = ?, costo = ?, fecha_limite = ?, multa_por_dia = ?, requiere_asistencia = ?, multa_inasistencia = ?, updated_at = NOW()
            WHERE id = ? AND grupo_id = ?
        ");
        if ($stmt->execute([
            $data['titulo'],
            (float)$data['costo'],
            $data['fechaLimite'] ?? null,
            (float)($data['multaPorDia'] ?? 0),
            isset($data['requiereAsistencia']) && $data['requiereAsistencia'] ? 1 : 0,
            (float)($data['multaInasistencia'] ?? 0),
            $actId,
            $grupoId
        ])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Editar Actividad', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Actividad #{$actId}: {$data['titulo']}", $dispositivoGlobal]);

            triggerFullSheetsSync($pdo, $grupoId);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'eliminarActividad':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $id = (int)($data['id'] ?? 0);
        if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $id, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Actividad no encontrada en este salón.']);
            exit;
        }

        $stmtP = $pdo->prepare("SELECT COUNT(*) as total FROM DSI_salon_pagos WHERE actividad_id = ? AND grupo_id = ?");
        $stmtP->execute([$id, $grupoId]);
        if ((int)$stmtP->fetch()['total'] > 0) {
            echo json_encode(['ok' => false, 'msj' => 'No se puede eliminar porque hay pagos registrados.']);
            exit;
        }

        $stmtTitle = $pdo->prepare("SELECT titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
        $stmtTitle->execute([$id, $grupoId]);
        $tituloAct = $stmtTitle->fetchColumn() ?: "ID: $id";

        $stmt = $pdo->prepare("DELETE FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$id, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Eliminar Actividad', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Eliminó la actividad: $tituloAct", $dispositivoGlobal]);

            triggerFullSheetsSync($pdo, $grupoId);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'obtenerActividadesSimplificadas':
        $stmt = $pdo->prepare("SELECT id, titulo FROM DSI_salon_actividades WHERE grupo_id = ? ORDER BY fecha_creacion DESC");
        $stmt->execute([$grupoId]);
        echo json_encode(['ok' => true, 'datos' => $stmt->fetchAll()]);
        break;

    case 'obtenerAsistencia':
        $id = (int)($data['actividadId'] ?? 0);
        if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $id, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Actividad no encontrada en este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT u.id as usuario_id, u.nombre, ug.tipo_integrante, ug.nombre_alumno, COALESCE(a.estado, 'pendiente') as estado 
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            LEFT JOIN DSI_salon_asistencias a ON u.id = a.usuario_id AND a.actividad_id = ? AND a.grupo_id = ?
            WHERE ug.grupo_id = ? AND ug.estado = 1
            ORDER BY u.nombre ASC
        ");
        $stmt->execute([$id, $grupoId, $grupoId]);
        echo json_encode(['ok' => true, 'datos' => $stmt->fetchAll()]);
        break;

    case 'guardarAsistenciaLote':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $actividadId = (int)($data['actividadId'] ?? 0);
        $asistencias = $data['asistencias'] ?? [];

        if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $actividadId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Actividad no encontrada en este salón.']);
            exit;
        }

        $stmtAct = $pdo->prepare("SELECT multa_inasistencia, titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
        $stmtAct->execute([$actividadId, $grupoId]);
        $act = $stmtAct->fetch();
        $multaBase = (float)($act['multa_inasistencia'] ?? 0);
        $tituloAct = $act['titulo'] ?? "ID: $actividadId";

        try {
            $pdo->beginTransaction();
            $stmtIns = $pdo->prepare("
                INSERT INTO DSI_salon_asistencias (grupo_id, actividad_id, usuario_id, estado, monto_multa) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE estado = VALUES(estado), monto_multa = VALUES(monto_multa)
            ");
            foreach ($asistencias as $asist) {
                $uid = (int)($asist['usuarioId'] ?? 0);
                if (!esMiembroActivoGrupo($pdo, $uid, $grupoId)) {
                    continue; // Ignorar IDs que no pertenezcan a este salón
                }
                $estado = $asist['estado'] ?? 'pendiente';
                $montoMulta = ($estado === 'falto') ? $multaBase : 0;
                $stmtIns->execute([$grupoId, $actividadId, $uid, $estado, $montoMulta]);
            }
            $pdo->commit();

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Guardar Asistencia', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Guardó asistencia para la actividad: $tituloAct", $dispositivoGlobal]);
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['ok' => false, 'msj' => $e->getMessage()]);
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Actividades: '$accion'"]);
        break;
}
