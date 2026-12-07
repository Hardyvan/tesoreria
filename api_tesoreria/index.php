<?php
/**
 * Enrutador Central Blindado (Multi-Salón / Multi-Tenant) - DSI Tesorería API
 * Punto de entrada único para la comunicación de la aplicación Flutter.
 */

// Configurar zona horaria de Perú de forma global y ocultar errores PHP al cliente
date_default_timezone_set('America/Lima');
ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

// 1. Configuración de CORS Profesional (incluyendo X-Firebase-Token)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-Firebase-Token");

// Manejo de Preflight OPTIONS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 2. Cargar dependencias core
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/middleware/auth.php';

// Cola para sincronizaciones diferidas (caso fallback)
$GLOBALS['sheets_sync_queue'] = [];
$GLOBALS['webhookGrupoActual'] = '';
$GLOBALS['grupoId'] = 0;

/**
 * Obtiene la URL de Webhook de Google Sheets exclusiva de un salón/grupo.
 * Solo el grupo 1 hereda el .env global si no tiene URL propia, evitando mezclar hojas entre salones.
 */
function obtenerWebhookGrupo($pdo, $grupoId) {
    try {
        $stmt = $pdo->prepare("SELECT google_sheet_url FROM DSI_grupos WHERE id = ? AND estado = 1 LIMIT 1");
        $stmt->execute([(int)$grupoId]);
        $url = trim((string)($stmt->fetchColumn() ?: ''));
        if (!empty($url)) {
            return $url;
        }
        if ((int)$grupoId === 1) {
            return trim((string)(getenv('GOOGLE_SHEET_WEBHOOK_URL') ?: ''));
        }
        return '';
    } catch (Exception $e) {
        return '';
    }
}

/**
 * Helpers de aislamiento Multi-Tenant
 */
function esMiembroActivoGrupo($pdo, $usuarioId, $grupoId) {
    $stmt = $pdo->prepare("SELECT 1 FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ? AND estado = 1 LIMIT 1");
    $stmt->execute([(int)$usuarioId, (int)$grupoId]);
    return (bool)$stmt->fetchColumn();
}

function esMiembroGrupoCualquierEstado($pdo, $usuarioId, $grupoId) {
    $stmt = $pdo->prepare("SELECT 1 FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ? LIMIT 1");
    $stmt->execute([(int)$usuarioId, (int)$grupoId]);
    return (bool)$stmt->fetchColumn();
}

function registroPerteneceAlGrupo($pdo, $tabla, $id, $grupoId) {
    $tablasPermitidas = [
        'DSI_salon_actividades',
        'DSI_salon_pagos',
        'DSI_salon_gastos',
        'DSI_salon_ingresos_extra',
        'DSI_salon_fondo_base',
        'DSI_salon_asistencias',
        'DSI_salon_auditoria'
    ];
    if (!in_array($tabla, $tablasPermitidas, true)) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT 1 FROM `{$tabla}` WHERE id = ? AND grupo_id = ? LIMIT 1");
    $stmt->execute([(int)$id, (int)$grupoId]);
    return (bool)$stmt->fetchColumn();
}

function enviarPeticionConRedireccionManual($url, $jsonData, $maxRedirecciones = 5) {
    if ($maxRedirecciones <= 0 || !validarUrlGoogleSheets($url)) {
        return false;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($jsonData)
    ]);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);

    if (($httpCode === 301 || $httpCode === 302 || $httpCode === 307 || $httpCode === 308) && !empty($redirectUrl)) {
        return enviarPeticionConRedireccionManualGet($redirectUrl, $maxRedirecciones - 1);
    }

    return ($httpCode === 200);
}

function enviarPeticionConRedireccionManualGet($url, $maxRedirecciones = 5) {
    if ($maxRedirecciones <= 0 || !validarUrlRedireccionGoogle($url)) {
        return false;
    }

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 6);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);

    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);

    if (($httpCode === 301 || $httpCode === 302 || $httpCode === 307 || $httpCode === 308) && !empty($redirectUrl)) {
        return enviarPeticionConRedireccionManualGet($redirectUrl, $maxRedirecciones - 1);
    }

    return ($httpCode === 200);
}

function sincronizarConGoogleSheets($action, $payload, $webhookUrlOverride = null) {
    $webhookUrl = ($webhookUrlOverride !== null)
        ? trim((string)$webhookUrlOverride)
        : trim((string)($GLOBALS['webhookGrupoActual'] ?? ''));

    if (empty($webhookUrl) || !validarUrlGoogleSheets($webhookUrl)) {
        return true; // Este salón no tiene Google Sheets válido configurado
    }

    $data = [
        'action' => $action,
        'grupo_id' => (int)($GLOBALS['grupoId'] ?? 0),
        'timestamp' => date('Y-m-d H:i:s'),
        'payload' => $payload
    ];

    $jsonData = json_encode($data);

    $GLOBALS['sheets_sync_queue'][] = [
        'url' => $webhookUrl,
        'json' => $jsonData
    ];
    return true;
}

function triggerFullSheetsSync($pdo, $grupoIdParam = null) {
    try {
        $gId = (int)($grupoIdParam ?? ($GLOBALS['grupoId'] ?? 0));
        if ($gId <= 0) {
            return false;
        }

        $webhookUrl = obtenerWebhookGrupo($pdo, $gId);
        if (empty($webhookUrl)) {
            return true; // Sin Google Sheet configurado para este salón
        }

        // 1. Obtener deudores del salón
        $stmtDeudores = $pdo->prepare("
            SELECT 
                u.id, u.nombre, ug.rol, u.celular, ug.tipo_integrante, ug.nombre_alumno,
                ((SELECT COALESCE(SUM(act.costo), 0) FROM DSI_salon_actividades act 
                  WHERE act.estado = 1 AND act.grupo_id = :g1
                  AND NOT EXISTS (
                      SELECT 1 FROM DSI_salon_exoneraciones ex 
                      WHERE ex.usuario_id = u.id AND ex.actividad_id = act.id AND ex.grupo_id = :g2
                  )) + 
                 (SELECT COALESCE(SUM(monto_multa), 0) FROM DSI_salon_asistencias WHERE usuario_id = u.id AND grupo_id = :g3 AND estado = 'falto')) as total_a_pagar,
                (SELECT COALESCE(SUM(monto), 0) FROM DSI_salon_pagos WHERE usuario_id = u.id AND grupo_id = :g4 AND confirmado = 1) as total_pagado
            FROM DSI_usuario_grupos ug
            JOIN DSI_salon_usuarios u ON u.id = ug.usuario_id
            WHERE ug.grupo_id = :g5 AND ug.estado = 1
            ORDER BY u.nombre ASC
        ");
        $stmtDeudores->execute([':g1' => $gId, ':g2' => $gId, ':g3' => $gId, ':g4' => $gId, ':g5' => $gId]);
        $resDeudores = $stmtDeudores->fetchAll(PDO::FETCH_ASSOC);

        // 2. Obtener pagos del salón
        $stmtPagos = $pdo->prepare("
            SELECT p.id, u.nombre as alumno, a.titulo as actividad, p.monto, p.monto_multa, p.metodo_pago, p.fecha_pago, admin.nombre as recaudador
            FROM DSI_salon_pagos p
            JOIN DSI_salon_usuarios u ON p.usuario_id = u.id
            JOIN DSI_salon_actividades a ON p.actividad_id = a.id
            LEFT JOIN DSI_salon_usuarios admin ON p.admin_id = admin.id
            WHERE p.confirmado = 1 AND p.grupo_id = ?
            ORDER BY p.fecha_pago DESC
        ");
        $stmtPagos->execute([$gId]);
        $resPagos = $stmtPagos->fetchAll(PDO::FETCH_ASSOC);

        // 3. Obtener gastos del salón
        $stmtGastos = $pdo->prepare("
            SELECT g.id, g.descripcion, a.titulo as actividad, u.nombre as responsable, g.monto, g.fecha_gasto, g.comprobante_url
            FROM DSI_salon_gastos g
            LEFT JOIN DSI_salon_actividades a ON g.actividad_id = a.id
            LEFT JOIN DSI_salon_usuarios u ON g.admin_id = u.id
            WHERE g.grupo_id = ?
            ORDER BY g.fecha_gasto DESC
        ");
        $stmtGastos->execute([$gId]);
        $resGastos = $stmtGastos->fetchAll(PDO::FETCH_ASSOC);

        // 4. Obtener ingresos extra del salón
        $stmtExtras = $pdo->prepare("
            SELECT i.id, i.descripcion, i.monto, i.fecha_ingreso, u.nombre as responsable
            FROM DSI_salon_ingresos_extra i
            LEFT JOIN DSI_salon_usuarios u ON i.admin_id = u.id
            WHERE i.grupo_id = ?
            ORDER BY i.fecha_ingreso DESC
        ");
        $stmtExtras->execute([$gId]);
        $resExtras = $stmtExtras->fetchAll(PDO::FETCH_ASSOC);

        // 5. Obtener fondo base del salón
        $stmtFondo = $pdo->prepare("SELECT monto, motivo, fecha_apertura FROM DSI_salon_fondo_base WHERE grupo_id = ? ORDER BY fecha_apertura DESC");
        $stmtFondo->execute([$gId]);
        $resFondo = $stmtFondo->fetchAll(PDO::FETCH_ASSOC);

        // 6. Obtener actividades activas del salón
        $stmtAct = $pdo->prepare("SELECT id, titulo, costo FROM DSI_salon_actividades WHERE estado = 1 AND grupo_id = ? ORDER BY fecha_creacion ASC");
        $stmtAct->execute([$gId]);
        $resActividades = $stmtAct->fetchAll(PDO::FETCH_ASSOC);

        // 7. Resumen General del salón
        $stmtI = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_pagos WHERE confirmado = 1 AND grupo_id = ?");
        $stmtI->execute([$gId]);
        $pagosVal = (float)$stmtI->fetchColumn();

        $stmtE = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_ingresos_extra WHERE grupo_id = ?");
        $stmtE->execute([$gId]);
        $extrasVal = (float)$stmtE->fetchColumn();

        $stmtG = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_gastos WHERE grupo_id = ?");
        $stmtG->execute([$gId]);
        $gastosVal = (float)$stmtG->fetchColumn();

        $stmtF = $pdo->prepare("SELECT COALESCE(SUM(monto), 0) as total FROM DSI_salon_fondo_base WHERE grupo_id = ?");
        $stmtF->execute([$gId]);
        $montoFondo = (float)$stmtF->fetchColumn();

        $payload = [
            'deudores' => $resDeudores,
            'pagos' => $resPagos,
            'gastos' => $resGastos,
            'extras' => $resExtras,
            'fondo_base' => $resFondo,
            'actividades' => $resActividades,
            'resumen' => [
                'totalIngresos' => $pagosVal + $extrasVal,
                'totalGastos' => $gastosVal,
                'fondoBase' => $montoFondo,
                'fondoBaseMotivo' => !empty($resFondo) ? ($resFondo[count($resFondo) - 1]['motivo'] ?? '') : '',
                'saldoCaja' => ($pagosVal + $extrasVal + $montoFondo) - $gastosVal
            ]
        ];

        return sincronizarConGoogleSheets('SINCRONIZAR_TODO', $payload, $webhookUrl);
    } catch (Exception $e) {
        return false;
    }
}

// Registrar función de apagado para liberar al cliente y procesar el fallback de Sheets en segundo plano
register_shutdown_function(function() {
    if (!empty($GLOBALS['sheets_sync_queue'])) {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        foreach ($GLOBALS['sheets_sync_queue'] as $item) {
            enviarPeticionConRedireccionManual($item['url'], $item['json']);
        }
    }
});

// 3. Verificar seguridad (API Key)
verificarSeguridadAPI();

// 3.1 Verificar Firebase ID Token si fue enviado (RS256 contra llaves oficiales de Google)
$firebaseAuth = verificarFirebaseIdToken();
$verifiedFirebaseUid = $firebaseAuth ? $firebaseAuth['uid'] : null;
$verifiedFirebaseEmail = $firebaseAuth ? $firebaseAuth['email'] : null;

// 4. Leer datos recibidos (JSON o FORM-DATA)
$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    $data = $_POST;
}

// 5. Determinar la acción
$accion = $data['accion'] ?? null;

if (!$accion && isset($_FILES['archivo'])) {
    $accion = 'subir_archivo';
}

if (!$accion) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'msj' => 'Acción no especificada en el enrutador de Tesorería.'
    ]);
    exit;
}

// 6. Obtener conexión a BD
$pdo = getDBConnection();

// Clasificación de acciones por alcance de autorización
$accionesPublicas = [
    'ping',
    'obtenerControlVersion',
    'verificarCelularEnUso',
];

$accionesDeUsuario = [
    'sincronizarUsuarioBD',
    'guardarPerfilCompletado',
    'aceptarTerminos',
    'actualizarElementoUsuario',
    'obtenerIdAdminActual',
    'crearGrupo',
    'unirseGrupo',
    'misGrupos',
    'subir_archivo',
];

$requiereTokenEstricto = strtolower((string)(getenv('REQUIRE_FIREBASE_TOKEN') ?: 'false')) === 'true';
if ($requiereTokenEstricto && !in_array($accion, $accionesPublicas, true) && empty($verifiedFirebaseUid)) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'msj' => 'Autenticación requerida. Actualiza la aplicación e inicia sesión nuevamente.'
    ]);
    exit;
}

// 7. Resolución Segura de Identidad del Usuario Autenticado
$authUserId = 0;
$authUserGlobalRol = 'Alumno';
$authUserEmail = '';

$uidParaResolver = $verifiedFirebaseUid ?: (isset($data['adminUid']) && !empty($data['adminUid']) ? $data['adminUid'] : '');

if (!empty($uidParaResolver)) {
    $stmtUser = $pdo->prepare("SELECT id, rol, email, estado FROM DSI_salon_usuarios WHERE uid = ? LIMIT 1");
    $stmtUser->execute([$uidParaResolver]);
    $rowUser = $stmtUser->fetch();
    if ($rowUser) {
        if ((int)$rowUser['estado'] === 0 && !in_array($accion, ['sincronizarUsuarioBD'], true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Tu cuenta se encuentra suspendida.']);
            exit;
        }
        $authUserId = (int)$rowUser['id'];
        $authUserGlobalRol = $rowUser['rol'];
        $authUserEmail = $rowUser['email'] ?? '';
    }
} elseif (empty($verifiedFirebaseUid) && isset($data['adminId']) && (int)$data['adminId'] > 0) {
    $stmtUser = $pdo->prepare("SELECT id, rol, email, estado FROM DSI_salon_usuarios WHERE id = ? LIMIT 1");
    $stmtUser->execute([(int)$data['adminId']]);
    $rowUser = $stmtUser->fetch();
    if ($rowUser) {
        if ((int)$rowUser['estado'] === 0) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'msj' => 'Tu cuenta se encuentra suspendida.']);
            exit;
        }
        $authUserId = (int)$rowUser['id'];
        $authUserGlobalRol = $rowUser['rol'];
        $authUserEmail = $rowUser['email'] ?? '';
    }
}

$esPlatformOwner = ($authUserId === 1 || strtolower($authUserEmail) === 'gurenge.leveling@gmail.com');

$dispositivoGlobal = $data['dispositivo'] ?? 'App Móvil';
$dispositivoGlobal = substr(strip_tags((string)$dispositivoGlobal), 0, 50);

// 8. Identificación y Autorización Multi-Salón (Rol por Grupo + Membresía Obligatoria)
$grupoId = (int)($data['grupoId'] ?? ($data['grupo_id'] ?? 0));
$adminId = $authUserId;
$adminRol = 'Miembro'; // Valor por defecto seguro: SIN privilegios hasta validar membresía en el grupo
$adminEmail = $authUserEmail;

if (!in_array($accion, $accionesPublicas, true) && !in_array($accion, $accionesDeUsuario, true)) {
    // Toda acción operativa exige usuario autenticado y pertenencia activa al salón solicitado
    if ($authUserId <= 0) {
        http_response_code(401);
        echo json_encode([
            'ok' => false,
            'msj' => 'Sesión no identificada. Inicia sesión para continuar.'
        ]);
        exit;
    }

    if ($grupoId <= 0) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'msj' => 'Debe especificar un salón o tesorería válida (grupoId).'
        ]);
        exit;
    }

    $stmtMemb = $pdo->prepare("
        SELECT ug.rol, ug.estado, g.estado as grupo_estado
        FROM DSI_usuario_grupos ug
        JOIN DSI_grupos g ON g.id = ug.grupo_id
        WHERE ug.usuario_id = ? AND ug.grupo_id = ?
        LIMIT 1
    ");
    $stmtMemb->execute([$authUserId, $grupoId]);
    $membresia = $stmtMemb->fetch();

    if (!$membresia || (int)$membresia['estado'] !== 1 || (int)$membresia['grupo_estado'] !== 1) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'msj' => 'Acceso denegado. No perteneces activamente a este salón o la tesorería está inactiva.'
        ]);
        exit;
    }

    // Fuente única de verdad: rol del usuario DENTRO de este salón específico
    $adminRol = $membresia['rol']; // 'SuperAdmin' | 'Admin' | 'Miembro'
    $GLOBALS['grupoId'] = $grupoId;
    $GLOBALS['webhookGrupoActual'] = obtenerWebhookGrupo($pdo, $grupoId);
} else {
    // Si una acción de usuario pasa un grupoId (ej. actualizarElementoUsuario por un admin),
    // resolvemos su rol dentro de ese grupo si es miembro.
    if ($authUserId > 0 && $grupoId > 0) {
        $stmtMemb = $pdo->prepare("SELECT rol FROM DSI_usuario_grupos WHERE usuario_id = ? AND grupo_id = ? AND estado = 1 LIMIT 1");
        $stmtMemb->execute([$authUserId, $grupoId]);
        $rolDetectado = $stmtMemb->fetchColumn();
        if ($rolDetectado) {
            $adminRol = $rolDetectado;
        }
        $GLOBALS['grupoId'] = $grupoId;
    }
}

// 8.2 Rate Limiting y autenticación obligatoria en endpoints sensibles (anti fuerza bruta / anti spam)
$clienteIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if ($accion === 'unirseGrupo') {
    verificarRateLimit('join_' . $clienteIp . '_' . $authUserId, 12, 600);
} elseif ($accion === 'subir_archivo') {
    if ($authUserId <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'msj' => 'Debes iniciar sesión para subir archivos.']);
        exit;
    }
    verificarRateLimit('upload_' . $clienteIp . '_' . $authUserId, 25, 600);
}

// 9. Enrutamiento Modular
try {
    switch ($accion) {
        // Notificaciones Push FCM por Salón (firma OAuth2 segura en servidor)
        case 'enviarNotificacionSalon':
            require_once __DIR__ . '/routes/notificaciones.php';
            break;

        // Gestión de Grupos / Salones (Multi-Tenant)
        case 'crearGrupo':
        case 'unirseGrupo':
        case 'misGrupos':
        case 'obtenerDetalleGrupo':
        case 'actualizarGrupo':
        case 'regenerarCodigoGrupo':
        case 'salirGrupo':
            require_once __DIR__ . '/routes/grupos.php';
            break;

        // Finanzas y Reportes
        case 'obtenerResumenGeneral':
        case 'obtenerHistorialKardex':
        case 'obtenerMetasActividades':
        case 'obtenerReporteAvanzado':
        case 'obtenerReporteDeudores':
        case 'obtenerDatosExcel':
        case 'establecerFondoBase':
        case 'vaciarFondoBase':
        case 'editarFondoBase':
        case 'obtenerDashboardAnalytics':
            require_once __DIR__ . '/routes/finanzas.php';
            break;

        // Pagos
        case 'registrarPago':
        case 'editarPago':
        case 'eliminarPago':
        case 'obtenerDatosFinanzasUsuario':
        case 'obtenerDetallePagosPorActividad':
            require_once __DIR__ . '/routes/pagos.php';
            break;

        // Actividades
        case 'listarActividades':
        case 'crearActividad':
        case 'editarActividad':
        case 'eliminarActividad':
        case 'obtenerActividadesSimplificadas':
        case 'obtenerAsistencia':
        case 'guardarAsistenciaLote':
            require_once __DIR__ . '/routes/actividades.php';
            break;

        // Gastos e Ingresos Extra
        case 'registrarGasto':
        case 'editarGasto':
        case 'eliminarGasto':
        case 'registrarIngresoExtra':
        case 'editarIngresoExtra':
        case 'eliminarIngresoExtra':
            require_once __DIR__ . '/routes/gastos.php';
            break;

        // Usuarios
        case 'sincronizarUsuarioBD':
        case 'guardarPerfilCompletado':
        case 'listarUsuariosCompleto':
        case 'listarCompaneros':
        case 'cambiarRolUsuario':
        case 'cambiarEstadoUsuario':
        case 'eliminarUsuario':
        case 'actualizarElementoUsuario':
        case 'sincronizarLoteOffline':
        case 'registrarAlumnoOffline':
        case 'verificarCelularEnUso':
        case 'aceptarTerminos':
        case 'fusionarUsuarios':
        case 'obtenerExoneracionesUsuario':
        case 'guardarExoneracion':
            require_once __DIR__ . '/routes/usuarios.php';
            break;

        // Mantenimiento y Sistema
        case 'ping':
        case 'debug_schema':
        case 'registrarAccion':
        case 'obtenerLogsAuditoria':
        case 'vaciarAuditoria':
        case 'obtenerResumenCaja':
        case 'obtenerIdAdminActual':
        case 'verificar_estado_usuarios':
        case 'obtenerControlVersion':
        case 'sincronizarTodoGoogleSheets':
            require_once __DIR__ . '/routes/mantenimiento.php';
            break;

        // Subida de archivos
        case 'subir_archivo':
            require_once __DIR__ . '/routes/uploads.php';
            break;

        default:
            http_response_code(404);
            echo json_encode([
                'ok' => false,
                'msj' => "Acción desconocida en el sistema de Tesorería: '$accion'"
            ]);
            break;
    }
} catch (Exception $e) {
    error_log('[InSOFT Tesoreria API Error][' . $accion . '] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'msj' => 'Error interno del servidor. Inténtalo nuevamente.'
    ]);
}
