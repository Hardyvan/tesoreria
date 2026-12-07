<?php
/**
 * Rutas de Gestión de Grupos / Salones (Multi-Tenant Seguro)
 * Soporta límite de alumnos/padres por salón, tipo de integrante y aislamiento total.
 */

function generarCodigoInvitacionUnico($pdo, $tipo = 'salon') {
    $prefijos = [
        'salon' => 'SAL',
        'deporte' => 'DEP',
        'vecinos' => 'VEC',
        'viaje' => 'VIA',
        'evento' => 'EVE',
        'general' => 'TES'
    ];
    $prefijo = $prefijos[$tipo] ?? 'SAL';
    $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    do {
        $sufijo = '';
        for ($i = 0; $i < 5; $i++) {
            $sufijo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }
        $codigo = $prefijo . '-' . $sufijo;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM DSI_grupos WHERE codigo_invitacion = ?");
        $stmt->execute([$codigo]);
        $existe = (int)$stmt->fetchColumn() > 0;
    } while ($existe);

    return $codigo;
}

switch ($accion) {
    // 1. Crear nuevo Salón / Tesorería
    case 'crearGrupo':
        $usuarioId = ($authUserId > 0) ? $authUserId : (int)($data['usuarioId'] ?? 0);
        if ($usuarioId <= 0) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'msj' => 'Debes iniciar sesión para crear una tesorería.']);
            exit;
        }

        $nombre = trim((string)($data['nombre'] ?? ''));
        $tipo = trim((string)($data['tipo'] ?? 'salon'));
        $institucion = trim((string)($data['institucion'] ?? ''));
        $gradoSeccion = trim((string)($data['grado_seccion'] ?? ''));
        $anioEscolar = (int)($data['anio_escolar'] ?? date('Y'));
        if ($anioEscolar < 2020 || $anioEscolar > 2100) $anioEscolar = (int)date('Y');
        $whatsapp = trim((string)($data['whatsapp_contacto'] ?? ''));

        // Límite por defecto 50 integrantes (máximo estándar 50; solo ampliable por plataforma en BD)
        $limiteMiembros = 50;
        if (isset($data['limite_miembros'])) {
            $solicitado = (int)$data['limite_miembros'];
            if ($solicitado >= 5 && $solicitado <= 50) {
                $limiteMiembros = $solicitado;
            } elseif ($esPlatformOwner && $solicitado >= 5 && $solicitado <= 500) {
                $limiteMiembros = $solicitado;
            }
        }

        if (empty($nombre)) {
            echo json_encode(['ok' => false, 'msj' => 'El nombre del salón o tesorería es obligatorio.']);
            exit;
        }

        $tiposValidos = ['salon', 'deporte', 'vecinos', 'viaje', 'evento', 'general'];
        if (!in_array($tipo, $tiposValidos, true)) {
            $tipo = 'salon';
        }

        // Si no proporcionó WhatsApp de contacto, usar el celular registrado del creador
        if (empty($whatsapp)) {
            $stmtCel = $pdo->prepare("SELECT celular FROM DSI_salon_usuarios WHERE id = ? LIMIT 1");
            $stmtCel->execute([$usuarioId]);
            $whatsapp = trim((string)($stmtCel->fetchColumn() ?: ''));
        }

        $codigoInvitacion = generarCodigoInvitacionUnico($pdo, $tipo);

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("
                INSERT INTO DSI_grupos (
                    nombre, tipo, codigo_invitacion, creador_id,
                    limite_miembros, institucion, grado_seccion, anio_escolar, whatsapp_contacto,
                    fecha_creacion, estado
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 1)
            ");
            $stmt->execute([
                $nombre,
                $tipo,
                $codigoInvitacion,
                $usuarioId,
                $limiteMiembros,
                empty($institucion) ? null : $institucion,
                empty($gradoSeccion) ? null : $gradoSeccion,
                $anioEscolar,
                empty($whatsapp) ? null : $whatsapp,
            ]);
            $nuevoGrupoId = (int)$pdo->lastInsertId();

            // Asignar al creador como SuperAdmin / Tesorero de este salón
            $stmtUser = $pdo->prepare("
                INSERT INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, tipo_integrante, fecha_ingreso, estado)
                VALUES (?, ?, 'SuperAdmin', 'Tesorero', NOW(), 1)
            ");
            $stmtUser->execute([$usuarioId, $nuevoGrupoId]);

            // Registrar en auditoría del propio salón
            $stmtAud = $pdo->prepare("
                INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha)
                VALUES (?, ?, 'Crear Tesorería', ?, ?, NOW())
            ");
            $stmtAud->execute([$usuarioId, $nuevoGrupoId, "Creó el salón '$nombre' ($codigoInvitacion)", $dispositivoGlobal]);

            $pdo->commit();

            echo json_encode([
                'ok' => true,
                'msj' => '¡Salón / Tesorería creada exitosamente!',
                'grupo' => [
                    'id' => $nuevoGrupoId,
                    'nombre' => $nombre,
                    'tipo' => $tipo,
                    'codigo_invitacion' => $codigoInvitacion,
                    'mi_rol' => 'SuperAdmin',
                    'rol' => 'SuperAdmin',
                    'tipo_integrante' => 'Tesorero',
                    'nombre_alumno' => null,
                    'total_miembros' => 1,
                    'limite_miembros' => $limiteMiembros,
                    'institucion' => empty($institucion) ? null : $institucion,
                    'grado_seccion' => empty($gradoSeccion) ? null : $gradoSeccion,
                    'anio_escolar' => $anioEscolar,
                    'whatsapp_contacto' => empty($whatsapp) ? null : $whatsapp,
                ]
            ]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['ok' => false, 'msj' => 'Error al crear la tesorería: ' . $e->getMessage()]);
        }
        break;

    // 2. Unirse a un Salón existente mediante Código de Invitación (con control de cupo)
    case 'unirseGrupo':
        $usuarioId = ($authUserId > 0) ? $authUserId : (int)($data['usuarioId'] ?? 0);
        if ($usuarioId <= 0) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'msj' => 'Debes iniciar sesión para unirte a un salón.']);
            exit;
        }

        $codigo = strtoupper(trim((string)($data['codigo'] ?? '')));
        $tipoIntegrante = trim((string)($data['tipo_integrante'] ?? 'Padre/Madre'));
        $nombreAlumno = trim((string)($data['nombre_alumno'] ?? ''));

        $tiposIntegranteValidos = ['Alumno', 'Padre/Madre', 'Apoderado'];
        if (!in_array($tipoIntegrante, $tiposIntegranteValidos, true)) {
            $tipoIntegrante = 'Padre/Madre';
        }

        if (empty($codigo)) {
            echo json_encode(['ok' => false, 'msj' => 'Ingresa el código de invitación.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT id, nombre, tipo, codigo_invitacion, limite_miembros, institucion, grado_seccion, anio_escolar, whatsapp_contacto, qr_yape_url, qr_plin_url
            FROM DSI_grupos
            WHERE codigo_invitacion = ? AND estado = 1
            LIMIT 1
        ");
        $stmt->execute([$codigo]);
        $grupo = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$grupo) {
            echo json_encode(['ok' => false, 'msj' => 'Código de invitación inválido o salón inactivo.']);
            exit;
        }

        $targetGrupoId = (int)$grupo['id'];
        $limiteMiembros = (int)($grupo['limite_miembros'] ?? 50);

        // Verificar si ya tuvo membresía
        $stmtCheck = $pdo->prepare("SELECT id, rol, estado, tipo_integrante, nombre_alumno FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ? LIMIT 1");
        $stmtCheck->execute([$usuarioId, $targetGrupoId]);
        $membresia = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($membresia) {
            if ((int)$membresia['estado'] !== 1) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'msj' => 'Tu acceso a este salón fue suspendido por el administrador.']);
                exit;
            }
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = ? AND estado = 1");
            $stmtCount->execute([$targetGrupoId]);
            $totalMiembros = (int)$stmtCount->fetchColumn();

            echo json_encode([
                'ok' => true,
                'msj' => 'Ya eres miembro de este salón.',
                'grupo' => [
                    'id' => $targetGrupoId,
                    'nombre' => $grupo['nombre'],
                    'tipo' => $grupo['tipo'],
                    'codigo_invitacion' => $grupo['codigo_invitacion'],
                    'mi_rol' => $membresia['rol'],
                    'rol' => $membresia['rol'],
                    'tipo_integrante' => $membresia['tipo_integrante'],
                    'nombre_alumno' => $membresia['nombre_alumno'],
                    'total_miembros' => $totalMiembros,
                    'limite_miembros' => $limiteMiembros,
                    'institucion' => $grupo['institucion'],
                    'grado_seccion' => $grupo['grado_seccion'],
                    'anio_escolar' => (int)($grupo['anio_escolar'] ?? date('Y')),
                    'whatsapp_contacto' => $grupo['whatsapp_contacto'],
                    'qr_yape_url' => $grupo['qr_yape_url'],
                    'qr_plin_url' => $grupo['qr_plin_url'],
                ]
            ]);
            exit;
        }

        // Control de capacidad / límite de alumnos o padres del salón
        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = ? AND estado = 1");
        $stmtCount->execute([$targetGrupoId]);
        $totalActual = (int)$stmtCount->fetchColumn();

        if ($totalActual >= $limiteMiembros) {
            echo json_encode([
                'ok' => false,
                'msj' => "Este salón alcanzó su cupo máximo de $limiteMiembros integrantes. Pide al tesorero ampliar el límite."
            ]);
            exit;
        }

        // Registrar como Miembro del salón
        $stmtJoin = $pdo->prepare("
            INSERT INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, tipo_integrante, nombre_alumno, fecha_ingreso, estado)
            VALUES (?, ?, 'Miembro', ?, ?, NOW(), 1)
        ");
        $stmtJoin->execute([
            $usuarioId,
            $targetGrupoId,
            $tipoIntegrante,
            empty($nombreAlumno) ? null : $nombreAlumno
        ]);

        echo json_encode([
            'ok' => true,
            'msj' => '¡Te has unido exitosamente a ' . $grupo['nombre'] . '!',
            'grupo' => [
                'id' => $targetGrupoId,
                'nombre' => $grupo['nombre'],
                'tipo' => $grupo['tipo'],
                'codigo_invitacion' => $grupo['codigo_invitacion'],
                'mi_rol' => 'Miembro',
                'rol' => 'Miembro',
                'tipo_integrante' => $tipoIntegrante,
                'nombre_alumno' => empty($nombreAlumno) ? null : $nombreAlumno,
                'total_miembros' => $totalActual + 1,
                'limite_miembros' => $limiteMiembros,
                'institucion' => $grupo['institucion'],
                'grado_seccion' => $grupo['grado_seccion'],
                'anio_escolar' => (int)($grupo['anio_escolar'] ?? date('Y')),
                'whatsapp_contacto' => $grupo['whatsapp_contacto'],
                'qr_yape_url' => $grupo['qr_yape_url'],
                'qr_plin_url' => $grupo['qr_plin_url'],
            ]
        ]);
        break;

    // 3. Listar todos los Salones / Tesorerías a los que pertenece el Usuario (SIN auto-join inseguro)
    case 'misGrupos':
        $usuarioId = ($authUserId > 0) ? $authUserId : (int)($data['usuarioId'] ?? 0);

        if ($usuarioId <= 0) {
            echo json_encode(['ok' => true, 'datos' => []]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT 
                g.id, g.nombre, g.tipo, g.codigo_invitacion, g.qr_yape_url, g.qr_plin_url, g.google_sheet_url,
                g.limite_miembros, g.institucion, g.grado_seccion, g.anio_escolar, g.whatsapp_contacto,
                ug.rol as mi_rol, ug.tipo_integrante, ug.nombre_alumno,
                (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as total_miembros
            FROM DSI_grupos g
            JOIN DSI_usuario_grupos ug ON g.id = ug.grupo_id
            WHERE ug.usuario_id = ? AND g.estado = 1 AND ug.estado = 1
            ORDER BY g.id ASC
        ");
        $stmt->execute([$usuarioId]);
        $grupos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'ok' => true,
            'datos' => $grupos
        ]);
        break;

    // 4. Obtener detalle del Salón activo (solo miembros validados por index.php)
    case 'obtenerDetalleGrupo':
        $stmt = $pdo->prepare("
            SELECT g.*, 
                   (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as total_miembros,
                   (SELECT COUNT(*) FROM DSI_salon_actividades WHERE grupo_id = g.id AND estado = 1) as total_actividades
            FROM DSI_grupos g 
            WHERE g.id = ? AND g.estado = 1
            LIMIT 1
        ");
        $stmt->execute([$grupoId]);
        $detalle = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$detalle) {
            echo json_encode(['ok' => false, 'msj' => 'Tesorería no encontrada.']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'grupo' => $detalle
        ]);
        break;

    // 5. Actualizar información del Salón (solo Admin/SuperAdmin de este salón)
    case 'actualizarGrupo':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo los administradores de este salón pueden modificarlo.']);
            exit;
        }

        $nombre = trim((string)($data['nombre'] ?? ''));
        $institucion = isset($data['institucion']) ? trim((string)$data['institucion']) : null;
        $gradoSeccion = isset($data['grado_seccion']) ? trim((string)$data['grado_seccion']) : null;
        $whatsapp = isset($data['whatsapp_contacto']) ? trim((string)$data['whatsapp_contacto']) : null;
        $qrYape = isset($data['qr_yape_url']) ? trim((string)$data['qr_yape_url']) : null;
        $qrPlin = isset($data['qr_plin_url']) ? trim((string)$data['qr_plin_url']) : null;
        $sheetUrl = isset($data['google_sheet_url']) ? trim((string)$data['google_sheet_url']) : null;

        if ($sheetUrl !== null && !validarUrlGoogleSheets($sheetUrl)) {
            http_response_code(400);
            echo json_encode([
                'ok' => false,
                'msj' => 'URL de Google Sheets inválida. Debe ser un enlace oficial de Google Apps Script (https://script.google.com/macros/s/.../exec).'
            ]);
            exit;
        }
        if ($qrYape !== null && $qrYape !== '' && strpos($qrYape, 'https://') !== 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'La URL del QR de Yape debe usar HTTPS.']);
            exit;
        }
        if ($qrPlin !== null && $qrPlin !== '' && strpos($qrPlin, 'https://') !== 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'La URL del QR de Plin debe usar HTTPS.']);
            exit;
        }

        $sets = [];
        $params = [];
        if (!empty($nombre)) { $sets[] = "nombre = ?"; $params[] = $nombre; }
        if ($institucion !== null) { $sets[] = "institucion = ?"; $params[] = empty($institucion) ? null : $institucion; }
        if ($gradoSeccion !== null) { $sets[] = "grado_seccion = ?"; $params[] = empty($gradoSeccion) ? null : $gradoSeccion; }
        if ($whatsapp !== null) { $sets[] = "whatsapp_contacto = ?"; $params[] = empty($whatsapp) ? null : $whatsapp; }
        if ($qrYape !== null) { $sets[] = "qr_yape_url = ?"; $params[] = empty($qrYape) ? null : $qrYape; }
        if ($qrPlin !== null) { $sets[] = "qr_plin_url = ?"; $params[] = empty($qrPlin) ? null : $qrPlin; }
        if ($sheetUrl !== null) { $sets[] = "google_sheet_url = ?"; $params[] = empty($sheetUrl) ? null : $sheetUrl; }

        if (empty($sets)) {
            echo json_encode(['ok' => true, 'msj' => 'Sin cambios que actualizar.']);
            exit;
        }

        $params[] = $grupoId;
        $stmtUp = $pdo->prepare("UPDATE DSI_grupos SET " . implode(', ', $sets) . " WHERE id = ?");
        $stmtUp->execute($params);

        $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Actualizar Salón', ?, ?, NOW())");
        $stmtAud->execute([$adminId, $grupoId, "Actualizó configuración del salón #$grupoId", $dispositivoGlobal]);

        echo json_encode([
            'ok' => true,
            'msj' => 'Configuración del salón actualizada con éxito.'
        ]);
        break;

    // 6. Regenerar Código de Invitación (solo SuperAdmin del salón, por seguridad si se filtró el código)
    case 'regenerarCodigoGrupo':
        if ($adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo el SuperAdmin del salón puede regenerar el código.']);
            exit;
        }

        $stmtTipo = $pdo->prepare("SELECT tipo FROM DSI_grupos WHERE id = ? LIMIT 1");
        $stmtTipo->execute([$grupoId]);
        $tipo = $stmtTipo->fetchColumn() ?: 'salon';

        $nuevoCodigo = generarCodigoInvitacionUnico($pdo, $tipo);
        $stmtUp = $pdo->prepare("UPDATE DSI_grupos SET codigo_invitacion = ? WHERE id = ?");
        $stmtUp->execute([$nuevoCodigo, $grupoId]);

        $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Regenerar Código', ?, ?, NOW())");
        $stmtAud->execute([$adminId, $grupoId, "Generó nuevo código de invitación: $nuevoCodigo", $dispositivoGlobal]);

        echo json_encode([
            'ok' => true,
            'codigo_invitacion' => $nuevoCodigo,
            'msj' => 'Código de invitación regenerado correctamente.'
        ]);
        break;

    // 7. Salir de un Salón
    case 'salirGrupo':
        if ($adminRol === 'SuperAdmin') {
            $stmtOtros = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = ? AND rol = 'SuperAdmin' AND usuario_id != ? AND estado = 1");
            $stmtOtros->execute([$grupoId, $adminId]);
            if ((int)$stmtOtros->fetchColumn() === 0) {
                echo json_encode([
                    'ok' => false,
                    'msj' => 'Eres el único SuperAdmin de este salón. Asigna otro SuperAdmin antes de salir.'
                ]);
                exit;
            }
        }

        $stmtDel = $pdo->prepare("DELETE FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ?");
        $stmtDel->execute([$adminId, $grupoId]);

        echo json_encode(['ok' => true, 'msj' => 'Has salido del salón correctamente.']);
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Acción desconocida en Grupos: '$accion'"]);
        break;
}
