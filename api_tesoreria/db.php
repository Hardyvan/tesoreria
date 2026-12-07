<?php
/**
 * Conexión Centralizada a Base de Datos - DSI Tesorería API
 * Carga de forma segura el archivo .env y establece conexión mediante PDO.
 */

// Configurar zona horaria de Perú
date_default_timezone_set('America/Lima');

function cargarEnv($ruta) {
    if (!file_exists($ruta)) return false;
    $lineas = file($ruta, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lineas as $linea) {
        if (strpos(trim($linea), '#') === 0) continue;
        if (strpos($linea, '=') !== false) {
            list($nombre, $valor) = explode('=', $linea, 2);
            $nombre = trim($nombre);
            $valor = trim(trim($valor), '"\'');
            putenv("$nombre=$valor");
            $_ENV[$nombre] = $valor;
        }
    }
}

function getDBConnection(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    // Cargar variables de entorno si no están presentes
    if (!isset($_ENV['DB_HOST'])) {
        cargarEnv(__DIR__ . '/.env');
    }

    $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'localhost');
    $db = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? '');
    $user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? '');
    $pass = getenv('DB_PASS') ?: ($_ENV['DB_PASS'] ?? '');
    $port = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? '3306');
    $charset = getenv('DB_CHARSET') ?: ($_ENV['DB_CHARSET'] ?? 'utf8mb4');

    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
    
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false, // Desactivar emulación para mayor seguridad
    ];

    try {
        $pdo = new PDO($dsn, $user, $pass, $options);
        
        // Configurar la zona horaria de la sesión de MySQL para Perú
        $pdo->exec("SET time_zone = '-05:00';");
        
        // Auto-creación de tabla de exoneraciones de actividades
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS DSI_salon_exoneraciones (
                usuario_id INT NOT NULL,
                actividad_id INT NOT NULL,
                fecha_exoneracion DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (usuario_id, actividad_id),
                FOREIGN KEY (usuario_id) REFERENCES DSI_salon_usuarios(id) ON DELETE CASCADE,
                FOREIGN KEY (actividad_id) REFERENCES DSI_salon_actividades(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ");
        
        return $pdo;
    } catch (\PDOException $e) {
        error_log('[InSOFT Tesoreria DB Error] ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok' => false,
            'msj' => 'Error temporal de conexión con la base de datos. Inténtalo nuevamente.'
        ]);
        exit;
    }
}

// Cargar automáticamente las variables de entorno al incluir este archivo
cargarEnv(__DIR__ . '/.env');
