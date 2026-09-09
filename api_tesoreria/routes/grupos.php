<?php
/**
 * Rutas de Gestión de Grupos / Tesorerías (Multi-Tenancy)
 * Permite crear nuevas tesorerías, unirse mediante código de invitación y listar las tesorerías del usuario.
 */

function generarCodigoInvitacionUnico($pdo, $tipo = 'general') {
    $prefijos = [
        'salon' => 'DSI',
        'deporte' => 'DEP',
        'vecinos' => 'VEC',
        'viaje' => 'VIA',
        'evento' => 'EVE',
        'general' => 'TES'
    ];
    $prefijo = $prefijos[$tipo] ?? 'TES';
    
    do {
        $numeroAleatorio = rand(1000, 9999);
        $codigo = $prefijo . '-' . $numeroAleatorio;
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM DSI_grupos WHERE codigo_invitacion = ?");
        $stmt->execute([$codigo]);
        $existe = (int)$stmt->fetchColumn() > 0;
    } while ($existe);
    
    return $codigo;
}

switch ($accion) {
    // 1. Crear nueva Tesorería / Grupo
    case 'crearGrupo':
        $nombre = trim($data['nombre'] ?? '');
        $tipo = trim($data['tipo'] ?? 'general');
        $usuarioId = (int)($data['usuarioId'] ?? ($adminId ?? 1));
        
        if (empty($nombre)) {
            echo json_encode(['ok' => false, 'msj' => 'El nombre de la tesorería es obligatorio.']);
            exit;
        }

        $tiposValidos = ['salon', 'deporte', 'vecinos', 'viaje', 'evento', 'general'];
        if (!in_array($tipo, $tiposValidos)) {
            $tipo = 'general';
        }

        $codigoInvitacion = generarCodigoInvitacionUnico($pdo, $tipo);

        $stmt = $pdo->prepare("
            INSERT INTO DSI_grupos (nombre, tipo, codigo_invitacion, creador_id, fecha_creacion, estado)
            VALUES (?, ?, ?, ?, NOW(), 1)
        ");
        $stmt->execute([$nombre, $tipo, $codigoInvitacion, $usuarioId]);
        $nuevoGrupoId = (int)$pdo->lastInsertId();

        // Asignar al creador como SuperAdmin de este grupo
        $stmtUser = $pdo->prepare("
            INSERT INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, fecha_ingreso, estado)
            VALUES (?, ?, 'SuperAdmin', NOW(), 1)
        ");
        $stmtUser->execute([$usuarioId, $nuevoGrupoId]);

        // Registrar en auditoría
        $stmtAud = $pdo->prepare("
            INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha)
            VALUES (?, ?, 'Crear Tesorería', ?, ?, NOW())
        ");
        $stmtAud->execute([$usuarioId, $nuevoGrupoId, "Creó la tesorería '$nombre' ($codigoInvitacion)", $dispositivoGlobal]);

        echo json_encode([
            'ok' => true,
            'msj' => '¡Tesorería creada exitosamente!',
            'grupo' => [
                'id' => $nuevoGrupoId,
                'nombre' => $nombre,
                'tipo' => $tipo,
                'codigo_invitacion' => $codigoInvitacion,
                'rol' => 'SuperAdmin'
            ]
        ]);
        break;

    // 2. Unirse a una Tesorería existente mediante Código de Invitación
    case 'unirseGrupo':
        $codigo = strtoupper(trim($data['codigo'] ?? ''));
        $usuarioId = (int)($data['usuarioId'] ?? ($adminId ?? 0));

        if (empty($codigo)) {
            echo json_encode(['ok' => false, 'msj' => 'Ingresa el código de invitación.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id, nombre, tipo, codigo_invitacion FROM DSI_grupos WHERE codigo_invitacion = ? AND estado = 1");
        $stmt->execute([$codigo]);
        $grupo = $stmt->fetch();

        if (!$grupo) {
            echo json_encode(['ok' => false, 'msj' => 'Código de invitación inválido o tesorería inactiva.']);
            exit;
        }

        $grupoId = (int)$grupo['id'];

        // Verificar si ya es miembro
        $stmtCheck = $pdo->prepare("SELECT id, rol FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ?");
        $stmtCheck->execute([$usuarioId, $grupoId]);
        $membresia = $stmtCheck->fetch();

        if ($membresia) {
            echo json_encode([
                'ok' => true,
                'msj' => 'Ya eres miembro de esta tesorería.',
                'grupo' => [
                    'id' => $grupoId,
                    'nombre' => $grupo['nombre'],
                    'tipo' => $grupo['tipo'],
                    'codigo_invitacion' => $grupo['codigo_invitacion'],
                    'rol' => $membresia['rol']
                ]
            ]);
            exit;
        }

        // Registrar como Miembro
        $stmtJoin = $pdo->prepare("
            INSERT INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, fecha_ingreso, estado)
            VALUES (?, ?, 'Miembro', NOW(), 1)
        ");
        $stmtJoin->execute([$usuarioId, $grupoId]);

        echo json_encode([
            'ok' => true,
            'msj' => '¡Te has unido exitosamente a ' . $grupo['nombre'] . '!',
            'grupo' => [
                'id' => $grupoId,
                'nombre' => $grupo['nombre'],
                'tipo' => $grupo['tipo'],
                'codigo_invitacion' => $grupo['codigo_invitacion'],
                'rol' => 'Miembro'
            ]
        ]);
        break;

    // 3. Listar todas las Tesorerías a las que pertenece el Usuario
    case 'misGrupos':
        $usuarioId = (int)($data['usuarioId'] ?? ($adminId ?? 0));

        if ($usuarioId <= 0) {
            echo json_encode(['ok' => true, 'datos' => []]);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT g.id, g.nombre, g.tipo, g.codigo_invitacion, g.qr_yape_url, g.qr_plin_url, g.google_sheet_url, ug.rol as mi_rol,
                   (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as total_miembros
            FROM DSI_grupos g
            JOIN DSI_usuario_grupos ug ON g.id = ug.grupo_id
            WHERE ug.usuario_id = ? AND g.estado = 1 AND ug.estado = 1
            ORDER BY g.id ASC
        ");
        $stmt->execute([$usuarioId]);
        $grupos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Si el usuario no tiene ningún grupo (ej. cuenta nueva), vincularlo automáticamente a Grupo 1
        if (empty($grupos)) {
            $pdo->prepare("INSERT IGNORE INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, fecha_ingreso, estado) VALUES (?, 1, 'Miembro', NOW(), 1)")->execute([$usuarioId]);
            $stmt->execute([$usuarioId]);
            $grupos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        echo json_encode([
            'ok' => true,
            'datos' => $grupos
        ]);
        break;

    // 4. Obtener detalle de una Tesorería específica
    case 'obtenerDetalleGrupo':
        $gId = (int)($data['grupoId'] ?? 1);
        $stmt = $pdo->prepare("
            SELECT g.*, 
                   (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as total_miembros,
                   (SELECT COUNT(*) FROM DSI_salon_actividades WHERE grupo_id = g.id AND estado = 1) as total_actividades
            FROM DSI_grupos g 
            WHERE g.id = ? AND g.estado = 1
        ");
        $stmt->execute([$gId]);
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

    // 5. Actualizar información de la Tesorería (QR Yape/Plin, Nombre, Sheet)
    case 'actualizarGrupo':
        $gId = (int)($data['grupoId'] ?? 1);
        $nombre = trim($data['nombre'] ?? '');
        $qrYape = trim($data['qr_yape_url'] ?? '');
        $qrPlin = trim($data['qr_plin_url'] ?? '');
        $sheetUrl = trim($data['google_sheet_url'] ?? '');

        // Validar que quien edita tenga permisos en este grupo
        $stmtPerm = $pdo->prepare("SELECT rol FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ?");
        $stmtPerm->execute([$adminId, $gId]);
        $rolEnGrupo = $stmtPerm->fetchColumn();

        if ($rolEnGrupo !== 'SuperAdmin' && $rolEnGrupo !== 'Admin') {
            echo json_encode(['ok' => false, 'msj' => 'Solo los administradores de esta tesorería pueden modificarla.']);
            exit;
        }

        $stmtUp = $pdo->prepare("
            UPDATE DSI_grupos 
            SET nombre = COALESCE(NULLIF(?, ''), nombre),
                qr_yape_url = ?,
                qr_plin_url = ?,
                google_sheet_url = ?
            WHERE id = ?
        ");
        $stmtUp->execute([$nombre, $qrYape, $qrPlin, $sheetUrl, $gId]);

        echo json_encode([
            'ok' => true,
            'msj' => 'Configuración de la tesorería actualizada con éxito.'
        ]);
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Acción desconocida en Grupos: '$accion'"]);
        break;
}
