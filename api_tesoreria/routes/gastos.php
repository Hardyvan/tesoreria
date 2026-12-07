<?php
/**
 * Rutas de Gestión de Gastos e Ingresos Extra - Tesorería API (Aislado por grupo_id)
 */

switch ($accion) {
    case 'registrarIngresoExtra':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => "No autorizado. Tu rol en este salón es: '$adminRol'"]);
            exit;
        }
        $descripcion = $data['descripcion'];
        $monto = (float)$data['monto'];
        $stmt = $pdo->prepare("INSERT INTO DSI_salon_ingresos_extra (grupo_id, descripcion, monto, fecha_ingreso, admin_id) VALUES (?, ?, ?, NOW(), ?)");
        if ($stmt->execute([$grupoId, $descripcion, $monto, $adminId])) {
            $ingresoId = $pdo->lastInsertId();
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Registrar Ingreso Extra', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Ingreso Extra S/ $monto: $descripcion", $dispositivoGlobal]);

            $stmtAdmin = $pdo->prepare("SELECT nombre FROM DSI_salon_usuarios WHERE id = ?");
            $stmtAdmin->execute([$adminId]);
            $adminRow = $stmtAdmin->fetch();
            $adminNombre = $adminRow ? $adminRow['nombre'] : "Admin ID: $adminId";

            sincronizarConGoogleSheets('INGRESO_EXTRA', [
                'id' => $ingresoId,
                'ingreso_id' => $ingresoId,
                'descripcion' => $descripcion,
                'monto' => $monto,
                'responsable' => $adminNombre,
                'registrado_por' => $adminId,
                'registrado_por_nombre' => $adminNombre,
                'fecha_ingreso' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['ok' => true]);
        } else {
            $err = $stmt->errorInfo();
            echo json_encode(['ok' => false, 'msj' => 'Error BD: ' . $err[2]]);
        }
        break;

    case 'registrarGasto':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $gasto = $data['gasto'] ?? [];
        $actId = !empty($gasto['actividadId']) ? (int)$gasto['actividadId'] : null;
        if ($actId !== null && !registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $actId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'La actividad seleccionada no pertenece a este salón.']);
            exit;
        }

        $compUrl = $gasto['comprobanteUrl'] ?? null;
        $descripcion = $gasto['descripcion'];
        $monto = (float)$gasto['monto'];

        $stmt = $pdo->prepare("INSERT INTO DSI_salon_gastos (grupo_id, descripcion, monto, fecha_gasto, comprobante_url, actividad_id, admin_id, usuario_id) VALUES (?, ?, ?, NOW(), ?, ?, ?, ?)");
        if ($stmt->execute([$grupoId, $descripcion, $monto, $compUrl, $actId, $adminId, $adminId])) {
            $gastoId = $pdo->lastInsertId();
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Registrar Gasto', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Gasto S/ $monto: $descripcion", $dispositivoGlobal]);

            $actividadTitulo = null;
            if ($actId) {
                $stmtAct = $pdo->prepare("SELECT titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
                $stmtAct->execute([$actId, $grupoId]);
                $actRow = $stmtAct->fetch();
                if ($actRow) $actividadTitulo = $actRow['titulo'];
            }

            $stmtAdmin = $pdo->prepare("SELECT nombre FROM DSI_salon_usuarios WHERE id = ?");
            $stmtAdmin->execute([$adminId]);
            $adminRow = $stmtAdmin->fetch();
            $adminNombre = $adminRow ? $adminRow['nombre'] : "Admin ID: $adminId";

            sincronizarConGoogleSheets('GASTO_NUEVO', [
                'id' => $gastoId,
                'gasto_id' => $gastoId,
                'descripcion' => $descripcion,
                'monto' => $monto,
                'actividad_id' => $actId,
                'actividad' => $actividadTitulo ?: "Gasto General",
                'actividad_titulo' => $actividadTitulo,
                'comprobante_url' => $compUrl,
                'responsable' => $adminNombre,
                'registrado_por' => $adminId,
                'registrado_por_nombre' => $adminNombre,
                'fecha_gasto' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'eliminarGasto':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $gastoId = (int)($data['gastoId'] ?? 0);

        $stmtOld = $pdo->prepare("SELECT monto, descripcion FROM DSI_salon_gastos WHERE id = ? AND grupo_id = ?");
        $stmtOld->execute([$gastoId, $grupoId]);
        $gastoOld = $stmtOld->fetch();
        if (!$gastoOld) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Gasto no encontrado en este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM DSI_salon_gastos WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$gastoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Eliminar Gasto', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Anuló el Gasto #$gastoId", $dispositivoGlobal]);

            sincronizarConGoogleSheets('GASTO_ELIMINADO', [
                'id' => $gastoId,
                'gasto_id' => $gastoId,
                'monto' => $gastoOld['monto'],
                'descripcion' => $gastoOld['descripcion']
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'editarGasto':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $gastoId = (int)($data['gastoId'] ?? 0);
        $nuevoMonto = (float)($data['nuevoMonto'] ?? 0);
        $nuevaDescripcion = isset($data['nuevaDescripcion']) ? $data['nuevaDescripcion'] : null;
        $nuevaActividadId = isset($data['nuevaActividadId']) ? $data['nuevaActividadId'] : null;

        if ($nuevaActividadId === 0 || $nuevaActividadId === '' || $nuevaActividadId === '0') {
            $nuevaActividadId = null;
        } elseif ($nuevaActividadId !== null) {
            $nuevaActividadId = (int)$nuevaActividadId;
            if (!registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $nuevaActividadId, $grupoId)) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'msj' => 'La actividad destino no pertenece a este salón.']);
                exit;
            }
        }

        $stmtOld = $pdo->prepare("SELECT descripcion, monto, actividad_id FROM DSI_salon_gastos WHERE id = ? AND grupo_id = ?");
        $stmtOld->execute([$gastoId, $grupoId]);
        $gastoOld = $stmtOld->fetch();
        if (!$gastoOld) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Gasto no encontrado en este salón.']);
            exit;
        }

        $descripcionFinal = ($nuevaDescripcion !== null) ? $nuevaDescripcion : $gastoOld['descripcion'];
        $actividadIdFinal = ($nuevaActividadId !== null) ? $nuevaActividadId : $gastoOld['actividad_id'];

        $stmt = $pdo->prepare("UPDATE DSI_salon_gastos SET monto = ?, descripcion = ?, actividad_id = ? WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$nuevoMonto, $descripcionFinal, $actividadIdFinal, $gastoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Editar Gasto', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Editó Gasto #$gastoId: Monto S/ $nuevoMonto, Desc: '$descripcionFinal'", $dispositivoGlobal]);

            $actividadTitulo = null;
            if ($actividadIdFinal) {
                $stmtAct = $pdo->prepare("SELECT titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
                $stmtAct->execute([$actividadIdFinal, $grupoId]);
                $actRow = $stmtAct->fetch();
                if ($actRow) $actividadTitulo = $actRow['titulo'];
            }

            sincronizarConGoogleSheets('GASTO_EDITADO', [
                'id' => $gastoId,
                'gasto_id' => $gastoId,
                'descripcion' => $descripcionFinal,
                'monto' => $nuevoMonto,
                'actividad_id' => $actividadIdFinal,
                'actividad' => $actividadTitulo ?: "Gasto General",
                'actividad_titulo' => $actividadTitulo,
                'fecha_gasto' => date('Y-m-d H:i:s')
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'eliminarIngresoExtra':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $ingresoId = (int)($data['ingresoId'] ?? 0);

        $stmtOld = $pdo->prepare("SELECT descripcion, monto FROM DSI_salon_ingresos_extra WHERE id = ? AND grupo_id = ?");
        $stmtOld->execute([$ingresoId, $grupoId]);
        $extraOld = $stmtOld->fetch();
        if (!$extraOld) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Ingreso extra no encontrado en este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM DSI_salon_ingresos_extra WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$ingresoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Eliminar Ingreso Extra', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Anuló el Ingreso Extra #$ingresoId", $dispositivoGlobal]);

            sincronizarConGoogleSheets('INGRESO_EXTRA_ELIMINADO', [
                'id' => $ingresoId,
                'ingreso_id' => $ingresoId,
                'descripcion' => $extraOld['descripcion'],
                'monto' => $extraOld['monto']
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'editarIngresoExtra':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $ingresoId = (int)($data['ingresoId'] ?? 0);
        $nuevoMonto = (float)($data['nuevoMonto'] ?? 0);
        $nuevaDescripcion = isset($data['nuevaDescripcion']) ? $data['nuevaDescripcion'] : null;

        $stmtOld = $pdo->prepare("SELECT descripcion, monto FROM DSI_salon_ingresos_extra WHERE id = ? AND grupo_id = ?");
        $stmtOld->execute([$ingresoId, $grupoId]);
        $extraOld = $stmtOld->fetch();
        if (!$extraOld) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Ingreso extra no encontrado en este salón.']);
            exit;
        }

        $descripcionFinal = ($nuevaDescripcion !== null) ? $nuevaDescripcion : $extraOld['descripcion'];

        $stmt = $pdo->prepare("UPDATE DSI_salon_ingresos_extra SET monto = ?, descripcion = ? WHERE id = ? AND grupo_id = ?");
        if ($stmt->execute([$nuevoMonto, $descripcionFinal, $ingresoId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Editar Ingreso Extra', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Editó Ingreso Extra #$ingresoId: Monto S/ $nuevoMonto, Desc: '$descripcionFinal'", $dispositivoGlobal]);

            sincronizarConGoogleSheets('INGRESO_EXTRA_EDITADO', [
                'id' => $ingresoId,
                'ingreso_id' => $ingresoId,
                'descripcion' => $descripcionFinal,
                'monto' => $nuevoMonto
            ]);

            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Gastos: '$accion'"]);
        break;
}
