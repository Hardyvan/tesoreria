<?php
/**
 * Rutas de Finanzas, Reportes y Kardex - Tesorería API (100% Aislado por grupo_id)
 */

switch ($accion) {
    case 'obtenerResumenGeneral':
        $stmtP = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ?");
        $stmtP->execute([$grupoId]);
        $pagos = (float)$stmtP->fetchColumn();

        $stmtE = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_ingresos_extra WHERE grupo_id = ?");
        $stmtE->execute([$grupoId]);
        $extras = (float)$stmtE->fetchColumn();

        $stmtG = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_gastos WHERE grupo_id = ?");
        $stmtG->execute([$grupoId]);
        $gastos = (float)$stmtG->fetchColumn();

        $stmtF = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtF->execute([$grupoId]);
        $fondoBase = (float)$stmtF->fetchColumn();

        $stmtFL = $pdo->prepare("SELECT motivo FROM DSI_salon_fondo_base WHERE grupo_id = ? ORDER BY id DESC LIMIT 1");
        $stmtFL->execute([$grupoId]);
        $motivoFondo = $stmtFL->fetch()['motivo'] ?? '';

        echo json_encode([
            'ok' => true,
            'resumen' => [
                'totalIngresos' => $pagos + $extras,
                'totalGastos'   => $gastos,
                'fondoBase'     => $fondoBase,
                'fondoBaseMotivo' => $motivoFondo,
                'saldoCaja'     => ($pagos + $extras + $fondoBase) - $gastos
            ]
        ]);
        break;

    case 'obtenerHistorialKardex':
        $limit = isset($data['limit']) ? (int)$data['limit'] : 20;
        $offset = isset($data['offset']) ? (int)$data['offset'] : 0;

        $sql = "
            SELECT 
                'I' AS tipo, p.id AS id_movimiento, CONCAT('Pago: ', u.nombre) AS descripcion, p.monto AS monto, p.fecha_pago AS fecha, p.actividad_id AS actividad_id
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            WHERE p.confirmado = 1 AND p.grupo_id = :g1

            UNION ALL

            SELECT 'E' AS tipo, g.id AS id_movimiento, g.descripcion AS descripcion, g.monto AS monto, g.fecha_gasto AS fecha, g.actividad_id AS actividad_id
            FROM DSI_salon_gastos g
            WHERE g.grupo_id = :g2

            UNION ALL

            SELECT 'X' AS tipo, i.id AS id_movimiento, i.descripcion AS descripcion, i.monto AS monto, i.fecha_ingreso AS fecha, NULL AS actividad_id
            FROM DSI_salon_ingresos_extra i
            WHERE i.grupo_id = :g3

            ORDER BY fecha DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':g1', $grupoId, PDO::PARAM_INT);
        $stmt->bindValue(':g2', $grupoId, PDO::PARAM_INT);
        $stmt->bindValue(':g3', $grupoId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $resultados = $stmt->fetchAll();
        foreach ($resultados as &$fila) {
            $fila['monto'] = (float)$fila['monto'];
            $fila['actividad_id'] = $fila['actividad_id'] !== null ? (int)$fila['actividad_id'] : null;
        }
        echo json_encode(['ok' => true, 'datos' => $resultados]);
        break;

    case 'obtenerReporteDeudores':
        $actividadId = isset($data['actividad_id']) ? (int)$data['actividad_id'] : 0;

        if ($actividadId > 0) {
            $stmtAct = $pdo->prepare("SELECT costo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?");
            $stmtAct->execute([$actividadId, $grupoId]);
            $actInfo = $stmtAct->fetch();
            if (!$actInfo) {
                echo json_encode(['ok' => true, 'datos' => []]);
                exit;
            }
            $costoActividad = (float)$actInfo['costo'];

            $sql = "
                SELECT 
                    u.id, 
                    u.nombre, 
                    u.foto_url,
                    u.celular,
                    ug.rol as rol_grupo,
                    ug.tipo_integrante,
                    ug.nombre_alumno,
                    (SELECT COUNT(1) FROM DSI_salon_exoneraciones WHERE usuario_id = u.id AND actividad_id = ? AND grupo_id = ?) as es_exonerado,
                    (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND actividad_id = ? AND grupo_id = ? AND estado = 'falto') as total_multas,
                    (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE usuario_id = u.id AND actividad_id = ? AND grupo_id = ? AND confirmado = 1) as total_pagado
                FROM DSI_usuario_grupos ug
                JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
                WHERE ug.grupo_id = ? AND ug.estado = 1
                ORDER BY u.nombre ASC
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$actividadId, $grupoId, $actividadId, $grupoId, $actividadId, $grupoId, $grupoId]);
            $results = $stmt->fetchAll();

            foreach ($results as &$fila) {
                $esExonerado = (int)$fila['es_exonerado'] > 0;
                $costoBase = $esExonerado ? 0.0 : $costoActividad;
                $totalMultas = (float)$fila['total_multas'];

                $totalPagar = $costoBase + $totalMultas;
                $totalPagado = (float)$fila['total_pagado'];
                $deuda = max(0.0, $totalPagar - $totalPagado);

                $fila['deuda'] = $deuda;
                if ($esExonerado && $deuda <= 0) {
                    $fila['estado'] = 'Exonerado';
                } else {
                    $fila['estado'] = $deuda > 0 ? 'Deudor' : 'Al día';
                }
                $fila['total_a_pagar'] = $totalPagar;
                $fila['total_pagado'] = $totalPagado;
            }
        } else {
            $sql = "
                SELECT 
                    u.id, 
                    u.nombre, 
                    u.foto_url,
                    u.celular,
                    ug.rol as rol_grupo,
                    ug.tipo_integrante,
                    ug.nombre_alumno,
                    ((SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                      WHERE act.estado = 1 AND act.grupo_id = ?
                      AND NOT EXISTS (
                          SELECT 1 FROM DSI_salon_exoneraciones ex 
                          WHERE ex.usuario_id = u.id AND ex.actividad_id = act.id AND ex.grupo_id = ?
                      )) + 
                     (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND grupo_id = ? AND estado = 'falto')) as total_a_pagar,
                    (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE usuario_id = u.id AND grupo_id = ? AND confirmado = 1) as total_pagado
                FROM DSI_usuario_grupos ug
                JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
                WHERE ug.grupo_id = ? AND ug.estado = 1
                ORDER BY u.nombre ASC
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$grupoId, $grupoId, $grupoId, $grupoId, $grupoId]);
            $results = $stmt->fetchAll();

            foreach ($results as &$fila) {
                $totalPagar = (float)$fila['total_a_pagar'];
                $totalPagado = (float)$fila['total_pagado'];
                $deuda = max(0.0, $totalPagar - $totalPagado);

                $fila['deuda'] = $deuda;
                $fila['estado'] = $deuda > 0 ? 'Deudor' : 'Al día';
                $fila['total_a_pagar'] = $totalPagar;
                $fila['total_pagado'] = $totalPagado;
            }
        }
        echo json_encode(['ok' => true, 'datos' => $results]);
        break;

    case 'obtenerMetasActividades':
        $sql = "
            SELECT 
              a.id, 
              a.titulo, 
              a.costo,
              (SELECT COUNT(1) FROM DSI_usuario_grupos ug 
               WHERE ug.grupo_id = :g1 AND ug.estado = 1
               AND NOT EXISTS (
                   SELECT 1 FROM DSI_salon_exoneraciones ex 
                   WHERE ex.usuario_id = ug.usuario_id AND ex.actividad_id = a.id AND ex.grupo_id = :g2
               )) as total_alumnos,
              (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos p WHERE p.actividad_id = a.id AND p.grupo_id = :g3 AND p.confirmado = 1) as recaudado,
              (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_gastos g WHERE g.actividad_id = a.id AND g.grupo_id = :g4) as gastado
            FROM DSI_salon_actividades a
            WHERE a.estado = 1 AND a.grupo_id = :g5
            ORDER BY a.fecha_creacion DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':g1' => $grupoId, ':g2' => $grupoId, ':g3' => $grupoId, ':g4' => $grupoId, ':g5' => $grupoId]);
        $results = $stmt->fetchAll();

        $lista = [];
        foreach ($results as $fila) {
            $costo = (float)$fila['costo'];
            $totalAlumnos = (int)$fila['total_alumnos'];
            $recaudado = (float)$fila['recaudado'];
            $gastado = (float)$fila['gastado'];

            $metaTotal = $costo * $totalAlumnos;
            $progreso = $metaTotal > 0 ? ($recaudado / $metaTotal) : 0.0;
            if ($progreso > 1.0) $progreso = 1.0;

            $lista[] = [
                'id' => $fila['id'],
                'titulo' => $fila['titulo'],
                'costo' => $costo,
                'meta_total' => $metaTotal,
                'recaudado' => $recaudado,
                'gastado' => $gastado,
                'saldo_disponible' => $recaudado - $gastado,
                'porcentaje_recaudacion' => $progreso,
            ];
        }
        echo json_encode(['ok' => true, 'datos' => $lista]);
        break;

    case 'obtenerReporteAvanzado':
        $inicio = $data['inicio'];
        $fin = $data['fin'];
        $inicioFull = $inicio . ' 00:00:00';
        $finFull = $fin . ' 23:59:59';

        $stmtI = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ? AND fecha_pago BETWEEN ? AND ?");
        $stmtI->execute([$grupoId, $inicioFull, $finFull]);
        $totalIngresos = (float)$stmtI->fetch()['total'];

        $stmtG = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_gastos WHERE grupo_id = ? AND fecha_gasto BETWEEN ? AND ?");
        $stmtG->execute([$grupoId, $inicioFull, $finFull]);
        $totalGastos = (float)$stmtG->fetch()['total'];

        $stmtE = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_ingresos_extra WHERE grupo_id = ? AND fecha_ingreso BETWEEN ? AND ?");
        $stmtE->execute([$grupoId, $inicioFull, $finFull]);
        $totalExtra = (float)$stmtE->fetch()['total'];

        $totalIngresos += $totalExtra;

        $sqlDes = "
            SELECT 
                a.id, a.titulo,
                (SELECT COALESCE(SUM(p.monto), 0) FROM DSI_salon_pagos p WHERE p.actividad_id = a.id AND p.grupo_id = ? AND p.confirmado = 1 AND p.fecha_pago BETWEEN ? AND ?) as ingresos,
                (SELECT COALESCE(SUM(g.monto), 0) FROM DSI_salon_gastos g WHERE g.actividad_id = a.id AND g.grupo_id = ? AND g.fecha_gasto BETWEEN ? AND ?) as gastos
            FROM DSI_salon_actividades a
            WHERE a.grupo_id = ?
            ORDER BY a.fecha_creacion DESC
        ";
        $stmtDes = $pdo->prepare($sqlDes);
        $stmtDes->execute([$grupoId, $inicioFull, $finFull, $grupoId, $inicioFull, $finFull, $grupoId]);
        $desgloseRaw = $stmtDes->fetchAll();
        $desglose = [];
        foreach ($desgloseRaw as $d) {
            $ing = (float)$d['ingresos'];
            $gas = (float)$d['gastos'];
            $desglose[] = ['titulo' => $d['titulo'], 'ingresos' => $ing, 'gastos' => $gas, 'utilidad' => $ing - $gas];
        }
        if ($totalExtra > 0) {
            array_unshift($desglose, ['titulo' => 'DONACIONES / EXTRAS', 'ingresos' => $totalExtra, 'gastos' => 0.0, 'utilidad' => $totalExtra]);
        }

        $sqlAdm = "
            SELECT admin_nombre, SUM(total) as total
            FROM (
                SELECT COALESCE(u.nombre, 'Sistema/Manual') as admin_nombre, p.monto as total
                FROM DSI_salon_pagos p
                LEFT JOIN DSI_salon_usuarios u ON p.admin_id = u.id
                WHERE p.confirmado = 1 AND p.grupo_id = ? AND p.fecha_pago BETWEEN ? AND ?
                
                UNION ALL
                
                SELECT COALESCE(u.nombre, 'Sistema/Manual') as admin_nombre, e.monto as total
                FROM DSI_salon_ingresos_extra e
                LEFT JOIN DSI_salon_usuarios u ON e.admin_id = u.id
                WHERE e.grupo_id = ? AND e.fecha_ingreso BETWEEN ? AND ?
            ) t
            GROUP BY admin_nombre
            ORDER BY total DESC
        ";
        $stmtAdm = $pdo->prepare($sqlAdm);
        $stmtAdm->execute([$grupoId, $inicioFull, $finFull, $grupoId, $inicioFull, $finFull]);
        $recaudacionAdmins = $stmtAdm->fetchAll();
        foreach ($recaudacionAdmins as &$ra) { $ra['total'] = (float)$ra['total']; }

        echo json_encode([
            'ok' => true,
            'totalIngresos' => $totalIngresos,
            'totalGastos' => $totalGastos,
            'utilidadNeta' => $totalIngresos - $totalGastos,
            'desglose' => $desglose,
            'recaudacionAdmins' => $recaudacionAdmins
        ]);
        break;

    case 'obtenerDatosExcel':
        // 1. Deudores del salón
        $stmtDeudores = $pdo->prepare("
            SELECT 
                u.id, u.nombre, ug.rol, u.celular, ug.tipo_integrante, ug.nombre_alumno,
                ((SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                  WHERE act.estado = 1 AND act.grupo_id = ?
                  AND NOT EXISTS (
                      SELECT 1 FROM DSI_salon_exoneraciones ex 
                      WHERE ex.usuario_id = u.id AND ex.actividad_id = act.id AND ex.grupo_id = ?
                  )) + 
                 (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND grupo_id = ? AND estado = 'falto')) as total_a_pagar,
                (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE usuario_id = u.id AND grupo_id = ? AND confirmado = 1) as total_pagado
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.grupo_id = ? AND ug.estado = 1
            ORDER BY u.nombre ASC
        ");
        $stmtDeudores->execute([$grupoId, $grupoId, $grupoId, $grupoId, $grupoId]);
        $resDeudores = $stmtDeudores->fetchAll();

        // 2. Pagos del salón
        $stmtPagos = $pdo->prepare("
            SELECT p.id, u.nombre as alumno, a.titulo as actividad, p.monto, p.monto_multa, p.metodo_pago, p.fecha_pago, admin.nombre as recaudador
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            LEFT JOIN DSI_salon_usuarios admin ON p.admin_id = admin.id
            WHERE p.confirmado = 1 AND p.grupo_id = ?
            ORDER BY p.fecha_pago DESC
        ");
        $stmtPagos->execute([$grupoId]);
        $resPagos = $stmtPagos->fetchAll();

        // 3. Gastos del salón
        $stmtGastos = $pdo->prepare("
            SELECT g.id, g.descripcion, a.titulo as actividad, u.nombre as responsable, g.monto, g.fecha_gasto, g.comprobante_url
            FROM DSI_salon_gastos g
            LEFT JOIN DSI_salon_actividades a ON g.actividad_id = a.id
            LEFT JOIN DSI_salon_usuarios u ON g.admin_id = u.id
            WHERE g.grupo_id = ?
            ORDER BY g.fecha_gasto DESC
        ");
        $stmtGastos->execute([$grupoId]);
        $resGastos = $stmtGastos->fetchAll();

        // 4. Extras del salón
        $stmtExtras = $pdo->prepare("
            SELECT i.id, i.descripcion, i.monto, i.fecha_ingreso, u.nombre as responsable
            FROM DSI_salon_ingresos_extra i
            LEFT JOIN DSI_salon_usuarios u ON i.admin_id = u.id
            WHERE i.grupo_id = ?
            ORDER BY i.fecha_ingreso DESC
        ");
        $stmtExtras->execute([$grupoId]);
        $resExtras = $stmtExtras->fetchAll();

        // 4.5 Asistencias del salón
        $stmtAsist = $pdo->prepare("
            SELECT u.nombre as alumno, a.titulo as actividad, asi.estado, asi.monto_multa, a.fecha_creacion
            FROM DSI_salon_asistencias asi
            JOIN DSI_salon_usuarios u ON asi.usuario_id = u.id
            JOIN DSI_salon_actividades a ON asi.actividad_id = a.id
            WHERE asi.grupo_id = ?
            ORDER BY a.fecha_creacion DESC, u.nombre ASC
        ");
        $stmtAsist->execute([$grupoId]);
        $resAsistencias = $stmtAsist->fetchAll();

        // 5. Fondo Base del salón
        $stmtFondo = $pdo->prepare("SELECT monto, motivo, fecha_apertura FROM DSI_salon_fondo_base WHERE grupo_id = ? ORDER BY fecha_apertura DESC");
        $stmtFondo->execute([$grupoId]);
        $resFondo = $stmtFondo->fetchAll();

        // 5.5 Actividades activas del salón
        $stmtAct = $pdo->prepare("SELECT id, titulo, costo FROM DSI_salon_actividades WHERE estado = 1 AND grupo_id = ? ORDER BY fecha_creacion ASC");
        $stmtAct->execute([$grupoId]);
        $resActividades = $stmtAct->fetchAll();

        // 6. Resumen General del salón
        $stmtI = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ?");
        $stmtI->execute([$grupoId]);
        $pagos = (float)$stmtI->fetchColumn();

        $stmtE = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_ingresos_extra WHERE grupo_id = ?");
        $stmtE->execute([$grupoId]);
        $extras = (float)$stmtE->fetchColumn();

        $stmtG = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_gastos WHERE grupo_id = ?");
        $stmtG->execute([$grupoId]);
        $gastos = (float)$stmtG->fetchColumn();

        $stmtF = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtF->execute([$grupoId]);
        $montoFondo = (float)$stmtF->fetchColumn();

        echo json_encode([
            'ok' => true,
            'deudores' => $resDeudores,
            'pagos' => $resPagos,
            'gastos' => $resGastos,
            'extras' => $resExtras,
            'asistencias' => $resAsistencias,
            'fondo_base' => $resFondo,
            'actividades' => $resActividades,
            'resumen' => [
                'totalIngresos' => $pagos + $extras,
                'totalGastos' => $gastos,
                'fondoBase' => $montoFondo,
                'fondoBaseMotivo' => !empty($resFondo) ? ($resFondo[count($resFondo) - 1]['motivo'] ?? '') : '',
                'saldoCaja' => ($pagos + $extras + $montoFondo) - $gastos
            ]
        ]);
        break;

    case 'establecerFondoBase':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $monto = (float)$data['monto'];
        $motivo = $data['motivo'];

        $stmt = $pdo->prepare("INSERT INTO DSI_salon_fondo_base (grupo_id, monto, motivo, fecha_apertura) VALUES (?, ?, ?, NOW())");
        if ($stmt->execute([$grupoId, $monto, $motivo])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Apertura Caja', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Fondo Base S/ $monto ($motivo)", $dispositivoGlobal]);

            sincronizarConGoogleSheets('APERTURA_CAJA', [
                'monto' => $monto,
                'motivo' => $motivo,
                'fecha_apertura' => date('Y-m-d H:i:s')
            ]);
            echo json_encode(['ok' => true]);
        } else {
            $err = $stmt->errorInfo();
            echo json_encode(['ok' => false, 'msj' => 'Error BD: ' . $err[2]]);
        }
        break;

    case 'vaciarFondoBase':
        if ($adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo SuperAdmin del salón']);
            exit;
        }
        $stmtDel = $pdo->prepare("DELETE FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtDel->execute([$grupoId]);

        $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Vaciar Fondo Base', 'Se vació el fondo base del salón', ?, NOW())");
        $stmtAud->execute([$adminId, $grupoId, $dispositivoGlobal]);

        sincronizarConGoogleSheets('CAJA_RESET', [
            'fecha_reset' => date('Y-m-d H:i:s')
        ]);

        echo json_encode(['ok' => true]);
        break;

    case 'editarFondoBase':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $nuevoMonto = (float)$data['nuevoMonto'];
        $stmtDel = $pdo->prepare("DELETE FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtDel->execute([$grupoId]);

        $stmt = $pdo->prepare("INSERT INTO DSI_salon_fondo_base (grupo_id, monto, motivo, fecha_apertura) VALUES (?, ?, 'Apertura Corregida', NOW())");
        if ($stmt->execute([$grupoId, $nuevoMonto])) {
            sincronizarConGoogleSheets('APERTURA_CAJA', [
                'monto' => $nuevoMonto,
                'motivo' => 'Apertura Corregida (Edición)',
                'fecha_apertura' => date('Y-m-d H:i:s')
            ]);
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    case 'obtenerDashboardAnalytics':
        $anio = $data['anio'] ?? date('Y');
        $mes = $data['mes'] ?? 'TODOS';
        $estadoFiltro = $data['estado'] ?? 'TODOS';

        $mesesMap = [
            'Enero' => 1, 'Febrero' => 2, 'Marzo' => 3, 'Abril' => 4, 'Mayo' => 5, 'Junio' => 6,
            'Julio' => 7, 'Agosto' => 8, 'Septiembre' => 9, 'Octubre' => 10, 'Noviembre' => 11, 'Diciembre' => 12
        ];

        // 1. KPIs Filtrados por grupo_id
        $sqlPagos = "SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ? AND YEAR(fecha_pago) = ?";
        $paramsPagos = [$grupoId, $anio];
        if ($mes !== 'TODOS' && isset($mesesMap[$mes])) {
            $sqlPagos .= " AND MONTH(fecha_pago) = ?";
            $paramsPagos[] = $mesesMap[$mes];
        }
        $stmtI = $pdo->prepare($sqlPagos);
        $stmtI->execute($paramsPagos);
        $pagos = (float)$stmtI->fetchColumn();

        $sqlExtra = "SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_ingresos_extra WHERE grupo_id = ? AND YEAR(fecha_ingreso) = ?";
        $paramsExtra = [$grupoId, $anio];
        if ($mes !== 'TODOS' && isset($mesesMap[$mes])) {
            $sqlExtra .= " AND MONTH(fecha_ingreso) = ?";
            $paramsExtra[] = $mesesMap[$mes];
        }
        $stmtE = $pdo->prepare($sqlExtra);
        $stmtE->execute($paramsExtra);
        $extras = (float)$stmtE->fetchColumn();
        $recaudadoTotal = $pagos + $extras;

        $sqlGastos = "SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_gastos WHERE grupo_id = ? AND YEAR(fecha_gasto) = ?";
        $paramsGastos = [$grupoId, $anio];
        if ($mes !== 'TODOS' && isset($mesesMap[$mes])) {
            $sqlGastos .= " AND MONTH(fecha_gasto) = ?";
            $paramsGastos[] = $mesesMap[$mes];
        }
        $stmtG = $pdo->prepare($sqlGastos);
        $stmtG->execute($paramsGastos);
        $gastos = (float)$stmtG->fetchColumn();

        // 2. Meta del salón considerando exoneraciones
        $stmtMeta = $pdo->prepare("
            SELECT COALESCE(SUM(costo_usuario), 0) FROM (
                SELECT 
                    (SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                     WHERE act.estado = 1 AND act.grupo_id = ?
                     AND NOT EXISTS (
                         SELECT 1 FROM DSI_salon_exoneraciones ex 
                         WHERE ex.usuario_id = ug.usuario_id AND ex.actividad_id = act.id AND ex.grupo_id = ?
                     )) as costo_usuario
                FROM DSI_usuario_grupos ug
                WHERE ug.grupo_id = ? AND ug.estado = 1
            ) t
        ");
        $stmtMeta->execute([$grupoId, $grupoId, $grupoId]);
        $metaTotal = (float)$stmtMeta->fetchColumn();

        $deudaPendiente = max(0.0, $metaTotal - $pagos);
        $progresoMeta = $metaTotal > 0 ? ($pagos / $metaTotal) : 0.0;

        // 3. Tendencias Mensuales del salón
        $tendenciasIngresos = array_fill(0, 12, 0);
        $tendenciasGastos = array_fill(0, 12, 0);

        $stmtTing = $pdo->prepare("SELECT MONTH(fecha_pago) as mes, SUM(monto) as total FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ? AND YEAR(fecha_pago) = ? GROUP BY MONTH(fecha_pago)");
        $stmtTing->execute([$grupoId, $anio]);
        foreach ($stmtTing->fetchAll() as $r) { $tendenciasIngresos[(int)$r['mes'] - 1] = (float)$r['total']; }

        $stmtTgas = $pdo->prepare("SELECT MONTH(fecha_gasto) as mes, SUM(monto) as total FROM DSI_salon_gastos WHERE grupo_id = ? AND YEAR(fecha_gasto) = ? GROUP BY MONTH(fecha_gasto)");
        $stmtTgas->execute([$grupoId, $anio]);
        foreach ($stmtTgas->fetchAll() as $r) { $tendenciasGastos[(int)$r['mes'] - 1] = (float)$r['total']; }

        // 4. Miembros del salón
        $stmtU = $pdo->prepare("
            SELECT 
                u.id, 
                u.nombre, 
                u.foto_url,
                u.celular,
                ug.tipo_integrante,
                ug.nombre_alumno,
                ((SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                  WHERE act.estado = 1 AND act.grupo_id = ?
                  AND NOT EXISTS (
                      SELECT 1 FROM DSI_salon_exoneraciones ex 
                      WHERE ex.usuario_id = u.id AND ex.actividad_id = act.id AND ex.grupo_id = ?
                  )) + 
                 (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND grupo_id = ? AND estado = 'falto')) as total_a_pagar,
                (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE usuario_id = u.id AND grupo_id = ? AND confirmado = 1 AND YEAR(fecha_pago) = ?) as total_pagado,
                (SELECT COUNT(1) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND grupo_id = ? AND estado = 'falto') as faltas
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.grupo_id = ? AND ug.estado = 1
            ORDER BY u.nombre ASC
        ");
        $stmtU->execute([$grupoId, $grupoId, $grupoId, $grupoId, $anio, $grupoId, $grupoId]);
        $resUsuarios = $stmtU->fetchAll();

        $usuariosFormateados = [];
        foreach ($resUsuarios as $u) {
            $deuda = (float)$u['total_a_pagar'] - (float)$u['total_pagado'];
            $faltas = (int)$u['faltas'];
            $estado = 'AL DÍA';
            if ($deuda > 0) {
                $estado = $faltas >= 3 ? 'CRÍTICO' : 'MOROSO';
            }
            if ($estadoFiltro !== 'TODOS' && $estadoFiltro !== $estado) {
                continue;
            }
            $usuariosFormateados[] = [
                'id' => $u['id'],
                'nombre' => $u['nombre'],
                'foto_url' => $u['foto_url'],
                'celular' => $u['celular'],
                'tipo_integrante' => $u['tipo_integrante'],
                'nombre_alumno' => $u['nombre_alumno'],
                'deuda' => max(0.0, $deuda),
                'faltas' => $faltas,
                'estado' => $estado
            ];
        }

        // 5. Alertas del salón
        $alertas = [];
        $stmtAct = $pdo->prepare("
            SELECT 
                a.titulo, 
                a.costo * (
                    SELECT COUNT(1) FROM DSI_usuario_grupos ug 
                    WHERE ug.grupo_id = ? AND ug.estado = 1
                    AND NOT EXISTS (
                        SELECT 1 FROM DSI_salon_exoneraciones ex 
                        WHERE ex.usuario_id = ug.usuario_id AND ex.actividad_id = a.id AND ex.grupo_id = ?
                    )
                ) as meta,
                (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE actividad_id = a.id AND grupo_id = ? AND confirmado = 1) as rec
            FROM DSI_salon_actividades a
            WHERE a.estado = 1 AND a.grupo_id = ?
        ");
        $stmtAct->execute([$grupoId, $grupoId, $grupoId, $grupoId]);

        foreach ($stmtAct->fetchAll() as $ac) {
            $metaA = (float)$ac['meta'];
            $recA = (float)$ac['rec'];
            if ($metaA > 0) {
                $porcentaje = ($recA / $metaA);
                if ($porcentaje < 0.5) {
                    $alertas[] = [
                        'tipo' => 'ACTIVIDAD',
                        'titulo' => 'Baja Recaudación',
                        'msj' => "La actividad '{$ac['titulo']}' está por debajo del 50% de su meta.",
                        'nivel' => 'warning'
                    ];
                } else if ($porcentaje >= 0.95) {
                    $alertas[] = [
                        'tipo' => 'ACTIVIDAD',
                        'titulo' => '¡Meta Alcanzada!',
                        'msj' => "La actividad '{$ac['titulo']}' ya superó el 95% de recaudación.",
                        'nivel' => 'success'
                    ];
                }
            }
        }

        $criticosCount = 0;
        foreach ($usuariosFormateados as $uf) {
            if ($uf['estado'] === 'CRÍTICO') $criticosCount++;
        }
        if ($criticosCount > 0) {
            $alertas[] = [
                'tipo' => 'USUARIO',
                'titulo' => 'Atención Urgente',
                'msj' => "Hay $criticosCount integrantes con deuda y más de 3 faltas acumuladas.",
                'nivel' => 'danger'
            ];
        }

        // Balance histórico real del salón
        $stmtGP = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ?");
        $stmtGP->execute([$grupoId]);
        $globalPagos = (float)$stmtGP->fetchColumn();

        $stmtGE = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_ingresos_extra WHERE grupo_id = ?");
        $stmtGE->execute([$grupoId]);
        $globalExtras = (float)$stmtGE->fetchColumn();

        $stmtGG = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_gastos WHERE grupo_id = ?");
        $stmtGG->execute([$grupoId]);
        $globalGastos = (float)$stmtGG->fetchColumn();

        $stmtGF = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtGF->execute([$grupoId]);
        $fondoBaseTotal = (float)$stmtGF->fetchColumn();

        $saldoRealGlobal = ($globalPagos + $globalExtras + $fondoBaseTotal) - $globalGastos;
        if ($saldoRealGlobal < 0) {
            $alertas[] = [
                'tipo' => 'CAJA',
                'titulo' => 'Déficit Crítico',
                'msj' => "¡Alerta! La caja del salón está en negativo. Los gastos superan el dinero ingresado.",
                'nivel' => 'danger'
            ];
        } else if ($gastos > $recaudadoTotal && $recaudadoTotal > 0) {
            $alertas[] = [
                'tipo' => 'CAJA',
                'titulo' => 'Gasto Elevado (Periodo)',
                'msj' => "En este periodo, los gastos superaron a los ingresos (se usó dinero de reserva).",
                'nivel' => 'warning'
            ];
        }

        echo json_encode([
            'ok' => true,
            'kpis' => [
                'ingresos' => $recaudadoTotal,
                'gastos' => $gastos,
                'deudaPendiente' => $deudaPendiente,
                'meta' => $metaTotal,
                'progreso' => $progresoMeta
            ],
            'tendencias' => [
                'ingresos' => $tendenciasIngresos,
                'gastos' => $tendenciasGastos
            ],
            'dona' => [
                ['titulo' => 'Recaudado', 'valor' => $pagos],
                ['titulo' => 'Deuda', 'valor' => $deudaPendiente]
            ],
            'usuarios' => $usuariosFormateados,
            'alertas' => $alertas
        ]);
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Finanzas: '$accion'"]);
        break;
}
