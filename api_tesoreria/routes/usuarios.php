<?php
/**
 * Rutas de Gestión de Usuarios, Alumnos y Padres de Familia - Tesorería API (Aislado por grupo_id)
 */

switch ($accion) {
    case 'verificarCelularEnUso':
        $celular = trim((string)($data['celular'] ?? ''));
        $excluirId = isset($data['excluirId']) ? (int)$data['excluirId'] : null;

        if (empty($celular)) {
            echo json_encode(['ok' => true, 'enUso' => false]);
            exit;
        }

        if ($excluirId !== null) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM DSI_salon_usuarios WHERE celular = ? AND id != ?");
            $stmt->execute([$celular, $excluirId]);
        } else {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM DSI_salon_usuarios WHERE celular = ?");
            $stmt->execute([$celular]);
        }

        $count = (int)$stmt->fetchColumn();
        echo json_encode(['ok' => true, 'enUso' => $count > 0]);
        break;

    case 'sincronizarUsuarioBD':
        // Si el cliente envió Firebase ID Token válido, usar estrictamente ese UID/email
        $uid = $verifiedFirebaseUid ?: trim((string)($data['uid'] ?? ''));
        $email = $verifiedFirebaseEmail ?: trim((string)($data['email'] ?? ''));
        $nombre = trim((string)($data['nombre'] ?? ''));
        $fotoGoogle = trim((string)($data['fotoGoogle'] ?? ''));

        if (empty($uid)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'UID de usuario requerido.']);
            exit;
        }

        $esSuperAdminEmail = (strtolower($email) === 'gurenge.leveling@gmail.com');

        if ($esSuperAdminEmail) {
            $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE email = ? AND id != 1")->execute([$email]);
            $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE uid = ? AND id != 1")->execute([$uid]);

            $stmt = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE id = 1");
            $stmt->execute();
            $user = $stmt->fetch();

            if ($user) {
                $pdo->prepare("UPDATE DSI_salon_usuarios SET uid = ?, email = ?, rol = 'SuperAdmin', estado = 1 WHERE id = 1")->execute([$uid, $email]);
                $stmt = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE id = 1");
                $stmt->execute();
                $user = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare("INSERT INTO DSI_salon_usuarios (id, uid, nombre, email, foto_url, rol, estado, fecha_registro) VALUES (1, ?, ?, ?, ?, 'SuperAdmin', 1, NOW())");
                $stmt->execute([$uid, $nombre, $email, $fotoGoogle]);
                $stmt = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE id = 1");
                $stmt->execute();
                $user = $stmt->fetch();
            }
        } else {
            // Coincidencia estricta por UID o por Email exacto (SIN auto-fusión global por nombre entre colegios)
            $stmt = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE uid = ? LIMIT 1");
            $stmt->execute([$uid]);
            $user = $stmt->fetch();

            if (!$user && !empty($email)) {
                $stmt = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if ($user) {
                    if ((int)$user['id'] === 1) {
                        http_response_code(403);
                        echo json_encode(['ok' => false, 'msj' => 'Conflicto de cuenta de administrador principal.']);
                        exit;
                    }
                    $pdo->prepare("UPDATE DSI_salon_usuarios SET uid = ? WHERE id = ?")->execute([$uid, $user['id']]);
                    $user['uid'] = $uid;
                }
            }
        }

        if ($user) {
            if (!empty($fotoGoogle) && empty($user['foto_url'])) {
                $pdo->prepare("UPDATE DSI_salon_usuarios SET foto_url = ? WHERE id = ?")->execute([$fotoGoogle, $user['id']]);
                $user['foto_url'] = $fotoGoogle;
            }
            if ((int)$user['estado'] === 0) {
                echo json_encode(['ok' => true, 'status' => 'bloqueado']);
                exit;
            }
            $rol = $esSuperAdminEmail ? 'SuperAdmin' : $user['rol'];
            $estadoStr = ((int)$user['estado'] === 1) ? 'activo' : 'inactivo';
            echo json_encode([
                'ok' => true,
                'status' => 'OK',
                'usuario' => [
                    'id' => (int)$user['id'],
                    'uid' => $uid,
                    'nombre' => $user['nombre'],
                    'celular' => $user['celular'] ?? '',
                    'email' => $user['email'] ?? '',
                    'foto_url' => $user['foto_url'] ?? '',
                    'rol' => $rol,
                    'direccion' => $user['direccion'] ?? '',
                    'edad' => (int)($user['edad'] ?? 0),
                    'sexo' => $user['sexo'] ?? '',
                    'estado' => $estadoStr,
                    'terminos_aceptados' => (int)($user['terminos_aceptados'] ?? 0)
                ]
            ]);
        } else {
            $rolAsignado = 'Alumno';
            $stmt = $pdo->prepare("INSERT INTO DSI_salon_usuarios (uid, nombre, email, foto_url, rol, fecha_registro, estado) VALUES (?, ?, ?, ?, ?, NOW(), 1)");
            $stmt->execute([$uid, $nombre, empty($email) ? null : $email, $fotoGoogle, $rolAsignado]);
            echo json_encode([
                'ok' => true,
                'status' => 'UsuarioNuevo',
                'usuario' => [
                    'id' => (int)$pdo->lastInsertId(),
                    'uid' => $uid,
                    'nombre' => $nombre,
                    'email' => $email,
                    'foto_url' => $fotoGoogle,
                    'rol' => $rolAsignado,
                    'celular' => '',
                    'terminos_aceptados' => 0
                ]
            ]);
        }
        break;

    case 'guardarPerfilCompletado':
        $uid = $verifiedFirebaseUid ?: trim((string)($data['uid'] ?? ''));
        $email = $verifiedFirebaseEmail ?: trim((string)($data['email'] ?? ''));
        $nombre = trim((string)($data['nombre'] ?? ''));
        $celular = trim((string)($data['celular'] ?? ''));
        $direccion = trim((string)($data['direccion'] ?? ''));
        $edad = (int)($data['edad'] ?? 0);
        $sexo = trim((string)($data['sexo'] ?? ''));
        $fotoUrl = trim((string)($data['fotoUrl'] ?? ''));

        $esSuperAdminEmail = (strtolower($email) === 'gurenge.leveling@gmail.com');

        if ($esSuperAdminEmail) {
            $id = 1;
            $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE email = ? AND id != 1")->execute([$email]);
            if (!empty($uid)) {
                $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE uid = ? AND id != 1")->execute([$uid]);
            }
            $stmt = $pdo->prepare("SELECT id FROM DSI_salon_usuarios WHERE id = 1");
            $stmt->execute();
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO DSI_salon_usuarios (id, uid, nombre, email, celular, direccion, edad, sexo, foto_url, rol, fecha_registro, estado) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, 'SuperAdmin', NOW(), 1)");
                $stmt->execute([$uid, $nombre, $email, $celular, $direccion, $edad, $sexo, $fotoUrl]);
            } else {
                $stmt = $pdo->prepare("UPDATE DSI_salon_usuarios SET nombre = ?, celular = ?, direccion = ?, edad = ?, sexo = ?, uid = ?, email = ?, rol = 'SuperAdmin', estado = 1 WHERE id = 1");
                $stmt->execute([$nombre, $celular, $direccion, $edad, $sexo, $uid, $email]);
            }
        } else {
            // Resolver SIEMPRE por uid autenticado (nunca permitir editar el perfil de otro usuario por ID arbitrario)
            $id = 0;
            if (!empty($uid)) {
                $stmt = $pdo->prepare("SELECT id FROM DSI_salon_usuarios WHERE uid = ? LIMIT 1");
                $stmt->execute([$uid]);
                $exist = $stmt->fetch();
                if ($exist) $id = (int)$exist['id'];
            }
            if ($id === 0 && !empty($email)) {
                $stmt = $pdo->prepare("SELECT id FROM DSI_salon_usuarios WHERE email = ? AND id != 1 LIMIT 1");
                $stmt->execute([$email]);
                $exist = $stmt->fetch();
                if ($exist) {
                    $id = (int)$exist['id'];
                    if (!empty($uid)) {
                        $pdo->prepare("UPDATE DSI_salon_usuarios SET uid = ? WHERE id = ?")->execute([$uid, $id]);
                    }
                }
            }

            if ($id === 0) {
                $stmt = $pdo->prepare("INSERT INTO DSI_salon_usuarios (uid, nombre, email, celular, direccion, edad, sexo, foto_url, rol, fecha_registro, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Alumno', NOW(), 1)");
                $stmt->execute([$uid, $nombre, empty($email) ? null : $email, $celular, $direccion, $edad, $sexo, $fotoUrl]);
                $id = (int)$pdo->lastInsertId();
            } elseif ($id > 1) {
                $stmt = $pdo->prepare("UPDATE DSI_salon_usuarios SET nombre = ?, celular = ?, direccion = ?, edad = ?, sexo = ? WHERE id = ?");
                $stmt->execute([$nombre, $celular, $direccion, $edad, $sexo, $id]);
            }
        }
        echo json_encode(['ok' => true, 'id' => $id]);
        break;

    // Lista completa SOLO de integrantes del salón activo (con rol y estado propios del salón)
    case 'listarUsuariosCompleto':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $stmt = $pdo->prepare("
            SELECT 
                u.id, u.nombre, u.celular, u.email, u.foto_url,
                ug.rol as rol,
                ug.tipo_integrante,
                ug.nombre_alumno,
                u.direccion, u.edad, u.sexo,
                ug.estado as estado_grupo,
                u.updated_at
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.grupo_id = ?
            ORDER BY u.nombre ASC
        ");
        $stmt->execute([$grupoId]);
        $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($datos as &$u) {
            $u['estado'] = ((int)$u['estado_grupo'] === 1) ? 'activo' : 'inactivo';
            unset($u['estado_grupo']);
        }
        echo json_encode(['ok' => true, 'datos' => $datos]);
        break;

    // Lista básica SOLO de compañeros activos del salón (sin datos sensibles)
    case 'listarCompaneros':
        $stmt = $pdo->prepare("
            SELECT u.id, u.nombre, u.foto_url, ug.rol as rol, ug.tipo_integrante, ug.nombre_alumno
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.grupo_id = ? AND ug.estado = 1
            ORDER BY u.nombre ASC
        ");
        $stmt->execute([$grupoId]);
        $datos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($datos as &$u) {
            $u['estado'] = 'activo';
        }
        echo json_encode(['ok' => true, 'datos' => $datos]);
        break;

    // Cambiar rol DENTRO del salón activo (no afecta otros salones)
    case 'cambiarRolUsuario':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $targetId = (int)($data['targetId'] ?? 0);
        $nuevoRolRaw = trim((string)($data['nuevoRol'] ?? 'Miembro'));

        // Normalizar roles heredados ('Alumno' -> 'Miembro')
        $nuevoRol = ($nuevoRolRaw === 'Alumno') ? 'Miembro' : $nuevoRolRaw;
        if (!in_array($nuevoRol, ['SuperAdmin', 'Admin', 'Miembro'], true)) {
            echo json_encode(['ok' => false, 'msj' => 'Rol no válido.']);
            exit;
        }
        if ($nuevoRol === 'SuperAdmin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo el SuperAdmin del salón puede nombrar otro SuperAdmin.']);
            exit;
        }

        // Verificar que el target pertenezca al salón
        $stmtTarget = $pdo->prepare("
            SELECT ug.rol, u.nombre
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.usuario_id = ? AND ug.grupo_id = ?
            LIMIT 1
        ");
        $stmtTarget->execute([$targetId, $grupoId]);
        $targetRow = $stmtTarget->fetch();
        if (!$targetRow) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario no pertenece a este salón.']);
            exit;
        }

        // Un Admin no puede degradar a un SuperAdmin, ni se puede dejar el salón sin SuperAdmin
        if ($targetRow['rol'] === 'SuperAdmin') {
            if ($adminRol !== 'SuperAdmin') {
                http_response_code(403);
                echo json_encode(['ok' => false, 'msj' => 'No puedes modificar el rol del SuperAdmin del salón.']);
                exit;
            }
            if ($nuevoRol !== 'SuperAdmin') {
                $stmtOtrosSA = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = ? AND rol = 'SuperAdmin' AND usuario_id != ? AND estado = 1");
                $stmtOtrosSA->execute([$grupoId, $targetId]);
                if ((int)$stmtOtrosSA->fetchColumn() === 0) {
                    echo json_encode(['ok' => false, 'msj' => 'El salón debe tener al menos un SuperAdmin activo.']);
                    exit;
                }
            }
        }

        $stmt = $pdo->prepare("UPDATE DSI_usuario_grupos SET rol = ? WHERE usuario_id = ? AND grupo_id = ?");
        if ($stmt->execute([$nuevoRol, $targetId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Cambiar Rol', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Cambió rol en salón de {$targetRow['nombre']} a $nuevoRol", $dispositivoGlobal]);
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    // Suspender o reactivar integrante SOLO dentro de este salón
    case 'cambiarEstadoUsuario':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $targetId = (int)($data['targetId'] ?? 0);
        $stmtTarget = $pdo->prepare("
            SELECT ug.rol, u.nombre
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.usuario_id = ? AND ug.grupo_id = ?
            LIMIT 1
        ");
        $stmtTarget->execute([$targetId, $grupoId]);
        $targetRow = $stmtTarget->fetch();
        if (!$targetRow) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario no pertenece a este salón.']);
            exit;
        }
        if ($targetRow['rol'] === 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No se puede suspender al SuperAdmin del salón.']);
            exit;
        }

        $nuevoEstado = $data['nuevoEstado'] ?? 'inactivo';
        $estadoInt = ($nuevoEstado === 'activo') ? 1 : 0;

        // Si se está reactivando, verificar límite de cupo del salón
        if ($estadoInt === 1) {
            $stmtCap = $pdo->prepare("
                SELECT g.limite_miembros,
                       (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as actuales
                FROM DSI_grupos g WHERE g.id = ?
            ");
            $stmtCap->execute([$grupoId]);
            $cap = $stmtCap->fetch();
            if ($cap && (int)$cap['actuales'] >= (int)$cap['limite_miembros']) {
                echo json_encode(['ok' => false, 'msj' => "Cupo máximo de {$cap['limite_miembros']} integrantes alcanzado."]);
                exit;
            }
        }

        $stmt = $pdo->prepare("UPDATE DSI_usuario_grupos SET estado = ? WHERE usuario_id = ? AND grupo_id = ?");
        if ($stmt->execute([$estadoInt, $targetId, $grupoId])) {
            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Cambiar Estado Usuario', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Cambió estado en salón de {$targetRow['nombre']} a $nuevoEstado", $dispositivoGlobal]);
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false]);
        }
        break;

    // Retirar integrante del salón (NUNCA borra cuentas globales activas de otros salones)
    case 'eliminarUsuario':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $targetId = (int)($data['targetId'] ?? 0);
        if ($targetId === $adminId) {
            echo json_encode(['ok' => false, 'msj' => 'No puedes eliminarte a ti mismo desde esta opción.']);
            exit;
        }

        $stmtTarget = $pdo->prepare("
            SELECT ug.rol, u.nombre, u.uid
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.usuario_id = ? AND ug.grupo_id = ?
            LIMIT 1
        ");
        $stmtTarget->execute([$targetId, $grupoId]);
        $targetRow = $stmtTarget->fetch();
        if (!$targetRow) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario no pertenece a este salón.']);
            exit;
        }
        if ($targetRow['rol'] === 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No se puede eliminar al SuperAdmin del salón.']);
            exit;
        }

        $pdo->beginTransaction();
        try {
            // Eliminar membresía de ESTE salón
            $pdo->prepare("DELETE FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ?")->execute([$targetId, $grupoId]);

            // Si era un alumno manual sin cuenta Firebase y sin otros salones ni pagos, limpiar registro huérfano
            if (empty($targetRow['uid']) && $targetId !== 1) {
                $stmtOtrosGrupos = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE usuario_id = ?");
                $stmtOtrosGrupos->execute([$targetId]);
                $stmtPagos = $pdo->prepare("SELECT COUNT(*) FROM DSI_salon_pagos WHERE usuario_id = ?");
                $stmtPagos->execute([$targetId]);
                if ((int)$stmtOtrosGrupos->fetchColumn() === 0 && (int)$stmtPagos->fetchColumn() === 0) {
                    $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE id = ?")->execute([$targetId]);
                }
            }

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Eliminar Usuario', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Retiró del salón a {$targetRow['nombre']}", $dispositivoGlobal]);

            $pdo->commit();
            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['ok' => false, 'msj' => 'Error al retirar integrante: ' . $e->getMessage()]);
        }
        break;

    // Fusionar ficha manual con cuenta real DENTRO del mismo salón
    case 'fusionarUsuarios':
        if ($adminRol !== 'SuperAdmin' && $adminRol !== 'Admin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        $idOrigen = (int)($data['idOrigen'] ?? 0);
        $idDestino = (int)($data['idDestino'] ?? 0);

        if ($idOrigen === $idDestino || $idOrigen <= 0 || $idDestino <= 0) {
            echo json_encode(['ok' => false, 'msj' => 'Selección inválida para fusionar.']);
            exit;
        }

        // Seguridad Multi-Tenant: ambos usuarios DEBEN pertenecer a este salón
        if (!esMiembroGrupoCualquierEstado($pdo, $idOrigen, $grupoId) || !esMiembroGrupoCualquierEstado($pdo, $idDestino, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Ambos integrantes deben pertenecer a este salón para fusionarse.']);
            exit;
        }

        try {
            $pdo->beginTransaction();

            $stmtUser = $pdo->prepare("SELECT * FROM DSI_salon_usuarios WHERE id = ?");
            $stmtUser->execute([$idOrigen]);
            $uOrigen = $stmtUser->fetch();

            $stmtUser->execute([$idDestino]);
            $uDestino = $stmtUser->fetch();

            if (!$uOrigen || !$uDestino) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'msj' => 'Uno de los usuarios no existe.']);
                exit;
            }

            // No fusionar dos cuentas con distintos UIDs de Firebase reales
            if (!empty($uOrigen['uid']) && !empty($uDestino['uid']) && $uOrigen['uid'] !== $uDestino['uid']) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'msj' => 'No se pueden fusionar dos cuentas vinculadas a correos distintos.']);
                exit;
            }

            $nombreOrigen = $uOrigen['nombre'];
            $nombreDestino = $uDestino['nombre'];

            // Transferir datos faltantes solo si el origen no tiene otros salones
            $stmtOtros = $pdo->prepare("SELECT COUNT(*) FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id != ?");
            $stmtOtros->execute([$idOrigen, $grupoId]);
            $origenTieneOtrosSalones = (int)$stmtOtros->fetchColumn() > 0;

            if (!$origenTieneOtrosSalones && empty($uDestino['uid']) && !empty($uOrigen['uid'])) {
                $pdo->prepare("UPDATE DSI_salon_usuarios SET uid = NULL WHERE id = ?")->execute([$idOrigen]);
                $pdo->prepare("UPDATE DSI_salon_usuarios SET uid = ?, email = COALESCE(NULLIF(email, ''), ?) WHERE id = ?")
                    ->execute([$uOrigen['uid'], $uOrigen['email'], $idDestino]);
            }

            // Migrar asistencias SOLO de este salón
            $pdo->prepare("
                DELETE a FROM DSI_salon_asistencias a
                WHERE a.usuario_id = :idOrigen AND a.grupo_id = :g1
                AND EXISTS (
                    SELECT 1 FROM (SELECT usuario_id, actividad_id, grupo_id FROM DSI_salon_asistencias) b
                    WHERE b.usuario_id = :idDestino AND b.actividad_id = a.actividad_id AND b.grupo_id = :g2
                )
            ")->execute([':idOrigen' => $idOrigen, ':idDestino' => $idDestino, ':g1' => $grupoId, ':g2' => $grupoId]);

            $pdo->prepare("UPDATE DSI_salon_asistencias SET usuario_id = :idDestino WHERE usuario_id = :idOrigen AND grupo_id = :g")
                ->execute([':idOrigen' => $idOrigen, ':idDestino' => $idDestino, ':g' => $grupoId]);

            // Migrar exoneraciones SOLO de este salón
            $pdo->prepare("
                DELETE e FROM DSI_salon_exoneraciones e
                WHERE e.usuario_id = :idOrigen AND e.grupo_id = :g1
                AND EXISTS (
                    SELECT 1 FROM (SELECT usuario_id, actividad_id, grupo_id FROM DSI_salon_exoneraciones) b
                    WHERE b.usuario_id = :idDestino AND b.actividad_id = e.actividad_id AND b.grupo_id = :g2
                )
            ")->execute([':idOrigen' => $idOrigen, ':idDestino' => $idDestino, ':g1' => $grupoId, ':g2' => $grupoId]);

            $pdo->prepare("UPDATE DSI_salon_exoneraciones SET usuario_id = :idDestino WHERE usuario_id = :idOrigen AND grupo_id = :g")
                ->execute([':idOrigen' => $idOrigen, ':idDestino' => $idDestino, ':g' => $grupoId]);

            // Migrar pagos SOLO de este salón
            $stmtP = $pdo->prepare("SELECT id, monto FROM DSI_salon_pagos WHERE usuario_id = ? AND grupo_id = ?");
            $stmtP->execute([$idOrigen, $grupoId]);
            $pagosMigrar = $stmtP->fetchAll();

            $pdo->prepare("UPDATE DSI_salon_pagos SET usuario_id = :idDestino WHERE usuario_id = :idOrigen AND grupo_id = :g")
                ->execute([':idOrigen' => $idOrigen, ':idDestino' => $idDestino, ':g' => $grupoId]);

            // Remover membresía duplicada del origen en ESTE salón
            $pdo->prepare("DELETE FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ?")->execute([$idOrigen, $grupoId]);

            // Si el origen era una ficha manual sin otros salones y sin cuenta, eliminar ficha huérfana
            if (!$origenTieneOtrosSalones && empty($uOrigen['uid']) && $idOrigen !== 1) {
                $pdo->prepare("DELETE FROM DSI_salon_usuarios WHERE id = ?")->execute([$idOrigen]);
            }

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Fusionar Usuarios', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Fusionó cuenta de '$nombreOrigen' en '$nombreDestino'", $dispositivoGlobal]);

            $pdo->commit();

            foreach ($pagosMigrar as $pago) {
                sincronizarConGoogleSheets('PAGO_EDITADO', [
                    'id' => $pago['id'],
                    'alumno' => $nombreDestino,
                    'monto' => (float)$pago['monto']
                ]);
            }

            echo json_encode(['ok' => true]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['ok' => false, 'msj' => 'Error al procesar la fusión: ' . $e->getMessage()]);
        }
        break;

    case 'actualizarElementoUsuario':
        $id = (int)($data['id'] ?? 0);
        $esPropio = ($authUserId > 0 && $id === $authUserId);
        $esAdminDelSalonDelTarget = ($grupoId > 0 && ($adminRol === 'Admin' || $adminRol === 'SuperAdmin') && esMiembroGrupoCualquierEstado($pdo, $id, $grupoId));

        if (!$esPropio && !$esAdminDelSalonDelTarget) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No puedes editar este perfil.']);
            exit;
        }

        if (isset($data['nombre']) && trim((string)$data['nombre']) !== '') {
            $pdo->prepare("UPDATE DSI_salon_usuarios SET nombre = ? WHERE id = ?")->execute([trim((string)$data['nombre']), $id]);
        }
        if (isset($data['celular'])) {
            $pdo->prepare("UPDATE DSI_salon_usuarios SET celular = ? WHERE id = ?")->execute([trim((string)$data['celular']), $id]);
        }
        if (isset($data['fotoUrl'])) {
            $pdo->prepare("UPDATE DSI_salon_usuarios SET foto_url = ? WHERE id = ?")->execute([trim((string)$data['fotoUrl']), $id]);
        }
        if ($esPropio && isset($data['fcmToken'])) {
            $pdo->prepare("UPDATE DSI_salon_usuarios SET fcm_token = ? WHERE id = ?")->execute([$data['fcmToken'], $id]);
        }
        // Actualizar datos propios del salón (tipo_integrante / nombre_alumno)
        if ($grupoId > 0 && isset($data['tipo_integrante'])) {
            $ti = trim((string)$data['tipo_integrante']);
            if (in_array($ti, ['Alumno', 'Padre/Madre', 'Apoderado', 'Tesorero'], true)) {
                $pdo->prepare("UPDATE DSI_usuario_grupos SET tipo_integrante = ? WHERE usuario_id = ? AND grupo_id = ?")->execute([$ti, $id, $grupoId]);
            }
        }
        if ($grupoId > 0 && array_key_exists('nombre_alumno', $data)) {
            $na = trim((string)($data['nombre_alumno'] ?? ''));
            $pdo->prepare("UPDATE DSI_usuario_grupos SET nombre_alumno = ? WHERE usuario_id = ? AND grupo_id = ?")->execute([empty($na) ? null : $na, $id, $grupoId]);
        }

        echo json_encode(['ok' => true]);
        break;

    case 'sincronizarLoteOffline':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'No autorizado']);
            exit;
        }
        foreach ($data['usuarios'] ?? [] as $u) {
            $uId = (int)($u['id'] ?? 0);
            if (!esMiembroGrupoCualquierEstado($pdo, $uId, $grupoId)) continue;
            $stmt = $pdo->prepare("SELECT updated_at FROM DSI_salon_usuarios WHERE id = ?");
            $stmt->execute([$uId]);
            $remoto = $stmt->fetch();
            if (!$remoto || !$remoto['updated_at'] || (new DateTime($u['updatedAt']) > new DateTime($remoto['updated_at']))) {
                $pdo->prepare("UPDATE DSI_salon_usuarios SET celular = ?, direccion = ?, edad = ?, sexo = ? WHERE id = ?")
                    ->execute([$u['celular'], $u['direccion'], $u['edad'], $u['sexo'], $uId]);
            }
        }
        foreach ($data['pagos'] ?? [] as $p) {
            $uId = (int)($p['usuarioId'] ?? 0);
            $aId = (int)($p['actividadId'] ?? 0);
            if (!esMiembroActivoGrupo($pdo, $uId, $grupoId) || !registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $aId, $grupoId)) {
                continue;
            }
            $ins = $pdo->prepare("INSERT INTO DSI_salon_pagos (grupo_id, usuario_id, actividad_id, monto, fecha_pago, metodo_pago, admin_id, confirmado) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $ins->execute([$grupoId, $uId, $aId, $p['montoPagado'], $p['fechaPago'], $p['metodoPago'], $adminId, $p['confirmado'] ? 1 : 0]);
        }
        echo json_encode(['ok' => true]);
        break;

    // Registro manual de Alumno o Padre de Familia dentro del salón activo (con validación de cupo)
    case 'registrarAlumnoOffline':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Solo los administradores del salón pueden agregar integrantes.']);
            exit;
        }

        $nombre = trim((string)($data['nombre'] ?? ''));
        $email = trim((string)($data['email'] ?? ''));
        $celular = trim((string)($data['celular'] ?? ''));
        $tipoIntegrante = trim((string)($data['tipo_integrante'] ?? 'Alumno'));
        $nombreAlumno = trim((string)($data['nombre_alumno'] ?? ''));

        if (!in_array($tipoIntegrante, ['Alumno', 'Padre/Madre', 'Apoderado'], true)) {
            $tipoIntegrante = 'Alumno';
        }

        if (empty($nombre)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'El nombre es obligatorio.']);
            exit;
        }

        // Validar límite de cupo del salón
        $stmtCap = $pdo->prepare("
            SELECT g.limite_miembros,
                   (SELECT COUNT(*) FROM DSI_usuario_grupos WHERE grupo_id = g.id AND estado = 1) as actuales
            FROM DSI_grupos g WHERE g.id = ?
        ");
        $stmtCap->execute([$grupoId]);
        $cap = $stmtCap->fetch();
        if ($cap && (int)$cap['actuales'] >= (int)$cap['limite_miembros']) {
            http_response_code(400);
            echo json_encode([
                'ok' => false,
                'msj' => "Este salón alcanzó su límite de {$cap['limite_miembros']} integrantes. Solicita ampliar el cupo."
            ]);
            exit;
        }

        $nuevoId = 0;

        // Si el correo ya existe en la plataforma, vincular directamente esa cuenta a este salón
        if (!empty($email)) {
            $stmtExist = $pdo->prepare("SELECT id FROM DSI_salon_usuarios WHERE email = ? LIMIT 1");
            $stmtExist->execute([$email]);
            $existId = (int)($stmtExist->fetchColumn() ?: 0);
            if ($existId > 0) {
                if (esMiembroGrupoCualquierEstado($pdo, $existId, $grupoId)) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'msj' => 'Esta persona ya está registrada en este salón.']);
                    exit;
                }
                $nuevoId = $existId;
            }
        }

        $pdo->beginTransaction();
        try {
            if ($nuevoId === 0) {
                $stmt = $pdo->prepare("INSERT INTO DSI_salon_usuarios (nombre, email, celular, rol, estado, fecha_registro) VALUES (?, ?, ?, 'Alumno', 1, NOW())");
                $stmt->execute([
                    $nombre,
                    empty($email) ? null : $email,
                    empty($celular) ? null : $celular,
                ]);
                $nuevoId = (int)$pdo->lastInsertId();
            }

            $stmtLink = $pdo->prepare("
                INSERT INTO DSI_usuario_grupos (usuario_id, grupo_id, rol, tipo_integrante, nombre_alumno, fecha_ingreso, estado)
                VALUES (?, ?, 'Miembro', ?, ?, NOW(), 1)
            ");
            $stmtLink->execute([
                $nuevoId,
                $grupoId,
                $tipoIntegrante,
                empty($nombreAlumno) ? null : $nombreAlumno
            ]);

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Registrar Integrante', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Agregó a $nombre ($tipoIntegrante) al salón", $dispositivoGlobal]);

            $pdo->commit();
            echo json_encode(['ok' => true, 'id' => $nuevoId]);
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['ok' => false, 'msj' => 'No se pudo registrar el integrante: ' . $e->getMessage()]);
        }
        break;

    case 'obtenerExoneracionesUsuario':
        $usuarioId = (int)($data['usuarioId'] ?? 0);
        if ($usuarioId === 0 || !esMiembroGrupoCualquierEstado($pdo, $usuarioId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Usuario no encontrado en este salón.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT actividad_id FROM DSI_salon_exoneraciones WHERE usuario_id = ? AND grupo_id = ?");
        $stmt->execute([$usuarioId, $grupoId]);
        $actividades = $stmt->fetchAll(PDO::FETCH_COLUMN);

        echo json_encode(['ok' => true, 'actividades' => array_map('intval', $actividades)]);
        break;

    case 'guardarExoneracion':
        if ($adminRol !== 'Admin' && $adminRol !== 'SuperAdmin') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Acción no autorizada.']);
            exit;
        }

        $usuarioId = (int)($data['usuarioId'] ?? 0);
        $actividadId = (int)($data['actividadId'] ?? 0);
        $exonerado = (bool)($data['exonerado'] ?? false);

        if ($usuarioId === 0 || $actividadId === 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'Datos insuficientes para exonerar.']);
            exit;
        }

        if (!esMiembroGrupoCualquierEstado($pdo, $usuarioId, $grupoId) || !registroPerteneceAlGrupo($pdo, 'DSI_salon_actividades', $actividadId, $grupoId)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'El usuario o la actividad no pertenecen a este salón.']);
            exit;
        }

        $stmtInfo = $pdo->prepare("
            SELECT 
                (SELECT nombre FROM DSI_salon_usuarios WHERE id = ?) as alumno_nombre, 
                (SELECT titulo FROM DSI_salon_actividades WHERE id = ? AND grupo_id = ?) as actividad_titulo
        ");
        $stmtInfo->execute([$usuarioId, $actividadId, $grupoId]);
        $info = $stmtInfo->fetch();
        $alumnoNombre = $info ? $info['alumno_nombre'] : "ID: $usuarioId";
        $actividadTitulo = $info ? $info['actividad_titulo'] : "Actividad ID: $actividadId";

        if ($exonerado) {
            $stmt = $pdo->prepare("INSERT IGNORE INTO DSI_salon_exoneraciones (grupo_id, usuario_id, actividad_id) VALUES (?, ?, ?)");
            $stmt->execute([$grupoId, $usuarioId, $actividadId]);

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Exonerar Alumno', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Exoneró a $alumnoNombre de $actividadTitulo", $dispositivoGlobal]);
        } else {
            $stmt = $pdo->prepare("DELETE FROM DSI_salon_exoneraciones WHERE usuario_id = ? AND actividad_id = ? AND grupo_id = ?");
            $stmt->execute([$usuarioId, $actividadId, $grupoId]);

            $stmtAud = $pdo->prepare("INSERT INTO DSI_salon_auditoria (admin_id, grupo_id, accion, detalle, dispositivo, fecha) VALUES (?, ?, 'Quitar Exoneracion', ?, ?, NOW())");
            $stmtAud->execute([$adminId, $grupoId, "Quitó exoneración a $alumnoNombre de $actividadTitulo", $dispositivoGlobal]);
        }

        triggerFullSheetsSync($pdo, $grupoId);

        echo json_encode(['ok' => true]);
        break;

    case 'aceptarTerminos':
        $usuarioId = ($authUserId > 0) ? $authUserId : (int)($data['usuarioId'] ?? 0);
        if ($usuarioId === 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'msj' => 'ID de usuario no identificado.']);
            exit;
        }
        $stmt = $pdo->prepare("UPDATE DSI_salon_usuarios SET terminos_aceptados = 1 WHERE id = ?");
        if ($stmt->execute([$usuarioId])) {
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false, 'msj' => 'Error al actualizar base de datos.']);
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['ok' => false, 'msj' => "Accion desconocida en Usuarios: '$accion'"]);
        break;
}
