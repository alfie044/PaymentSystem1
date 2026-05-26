<?php
/**
 * School Payment Management System - PHP + MySQL backend
 *
 * Save as: school_payment_api.php
 *
 * Update these DB settings:
 *   DB_HOST, DB_NAME, DB_USER, DB_PASS
 *
 * Example usage:
 *   GET  /school_payment_api.php?resource=bootstrap
 *   GET  /school_payment_api.php?resource=students
 *   POST /school_payment_api.php?resource=students
 *   POST /school_payment_api.php?resource=payments
 *
 * All requests/responses are JSON.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

date_default_timezone_set('Asia/Manila');

// ---------------------------
// DB CONFIG
// ---------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'school_payment_db');
define('DB_USER', 'root');
define('DB_PASS', '');

function pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    initDb($pdo);
    return $pdo;
}

function initDb(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS meta (
        meta_key VARCHAR(100) PRIMARY KEY,
        meta_value TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id VARCHAR(64) PRIMARY KEY,
        username VARCHAR(100) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(30) NOT NULL,
        name VARCHAR(120) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS students (
        id VARCHAR(64) PRIMARY KEY,
        student_no VARCHAR(50) NOT NULL UNIQUE,
        name VARCHAR(160) NOT NULL,
        guardian VARCHAR(160) NOT NULL,
        contact VARCHAR(50) NOT NULL,
        email VARCHAR(190) NULL,
        year_section VARCHAR(120) NOT NULL,
        school_year VARCHAR(30) NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        INDEX idx_students_name (name),
        INDEX idx_students_section (year_section),
        INDEX idx_students_no (student_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS events (
        id VARCHAR(64) PRIMARY KEY,
        name VARCHAR(160) NOT NULL,
        section VARCHAR(120) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        event_date DATE NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_events_section (section),
        INDEX idx_events_date (event_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id VARCHAR(64) PRIMARY KEY,
        student_id VARCHAR(64) NOT NULL,
        student_no VARCHAR(50) NOT NULL,
        student_name VARCHAR(160) NOT NULL,
        event_id VARCHAR(64) NULL,
        event_name VARCHAR(160) NOT NULL,
        section VARCHAR(120) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        note TEXT NULL,
        method VARCHAR(40) NOT NULL DEFAULT 'Cash',
        reference_no VARCHAR(120) NULL,
        paid_at DATETIME NOT NULL,
        type VARCHAR(30) NOT NULL DEFAULT 'payment',
        INDEX idx_payments_student (student_id),
        INDEX idx_payments_student_no (student_no),
        INDEX idx_payments_paid_at (paid_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
        id VARCHAR(64) PRIMARY KEY,
        student_id VARCHAR(64) NULL,
        student_no VARCHAR(50) NOT NULL,
        student_name VARCHAR(160) NOT NULL,
        type VARCHAR(80) NOT NULL,
        message TEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'unread',
        created_at DATETIME NOT NULL,
        read_at DATETIME NULL,
        INDEX idx_notifications_student (student_id),
        INDEX idx_notifications_status (status),
        INDEX idx_notifications_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS qr_logs (
        id VARCHAR(64) PRIMARY KEY,
        student_id VARCHAR(64) NULL,
        student_no VARCHAR(50) NOT NULL,
        student_name VARCHAR(160) NOT NULL,
        scanner_type VARCHAR(50) NOT NULL,
        role VARCHAR(40) NOT NULL,
        decoded_text TEXT NULL,
        valid TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL,
        INDEX idx_qr_student (student_id),
        INDEX idx_qr_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Seed default admin/user accounts if empty.
    $count = (int)$pdo->query("SELECT COUNT(*) AS c FROM users")->fetch()['c'];
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT INTO users (id, username, password_hash, role, name) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([uid(), 'admin', password_hash('admin123', PASSWORD_DEFAULT), 'Admin', 'Admin User']);
        $stmt->execute([uid(), 'user', password_hash('user123', PASSWORD_DEFAULT), 'User', 'Staff User']);
    }

    // Default student counter.
    $stmt = $pdo->prepare("INSERT IGNORE INTO meta (meta_key, meta_value) VALUES ('student_counter', '1000')");
    $stmt->execute();
}

function uid(): string
{
    try {
        return bin2hex(random_bytes(16));
    } catch (Throwable $e) {
        return uniqid('id_', true);
    }
}

function jsonInput(): array
{
    $raw = file_get_contents('php://input');
    if (!$raw) return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond(bool $ok, string $message, array $data = [], int $status = 200): void
{
    http_response_code($status);
    echo json_encode([
        'ok' => $ok,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function getCounter(PDO $pdo): int
{
    $stmt = $pdo->prepare("SELECT meta_value FROM meta WHERE meta_key = 'student_counter' LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    return $row ? (int)$row['meta_value'] : 1000;
}

function setCounter(PDO $pdo, int $value): void
{
    $stmt = $pdo->prepare("UPDATE meta SET meta_value = ? WHERE meta_key = 'student_counter'");
    $stmt->execute([(string)$value]);
}

function nextStudentNo(PDO $pdo): string
{
    $n = getCounter($pdo) + 1;
    setCounter($pdo, $n);
    return 'DCT-' . $n;
}

function money(float|int|string|null $value): float
{
    return round((float)($value ?? 0), 2);
}

function fetchAll(PDO $pdo, string $table, string $orderBy = 'created_at DESC'): array
{
    $stmt = $pdo->query("SELECT * FROM {$table} ORDER BY {$orderBy}");
    return $stmt->fetchAll();
}

function findStudentById(PDO $pdo, string $studentId): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
    $stmt->execute([$studentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function getDue(PDO $pdo, string $studentSection): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) AS due FROM events WHERE section = 'All Sections' OR section = ?");
    $stmt->execute([$studentSection]);
    return money($stmt->fetch()['due'] ?? 0);
}

function getPaid(PDO $pdo, string $studentId): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) AS paid FROM payments WHERE student_id = ?");
    $stmt->execute([$studentId]);
    return money($stmt->fetch()['paid'] ?? 0);
}

function getBalance(PDO $pdo, string $studentSection, string $studentId): float
{
    return max(0, getDue($pdo, $studentSection) - getPaid($pdo, $studentId));
}

function getStatus(PDO $pdo, string $studentSection, string $studentId): string
{
    $due = getDue($pdo, $studentSection);
    $paid = getPaid($pdo, $studentId);
    $balance = getBalance($pdo, $studentSection, $studentId);

    if ($due <= 0 && $paid <= 0) return 'Unpaid';
    if ($balance <= 0) return 'Paid';
    if ($paid > 0) return 'Partial';
    return 'Unpaid';
}

function studentSummary(PDO $pdo, array $student): array
{
    $due = getDue($pdo, $student['year_section']);
    $paid = getPaid($pdo, $student['id']);
    $balance = max(0, $due - $paid);

    return [
        'id' => $student['id'],
        'studentNo' => $student['student_no'],
        'name' => $student['name'],
        'guardian' => $student['guardian'],
        'contact' => $student['contact'],
        'email' => $student['email'],
        'yearSection' => $student['year_section'],
        'schoolYear' => $student['school_year'],
        'createdAt' => $student['created_at'],
        'updatedAt' => $student['updated_at'],
        'due' => $due,
        'paid' => $paid,
        'balance' => $balance,
        'status' => getStatus($pdo, $student['year_section'], $student['id'])
    ];
}

function bootResponse(PDO $pdo): array
{
    $students = array_map(fn($s) => studentSummary($pdo, $s), fetchAll($pdo, 'students'));
    $events = fetchAll($pdo, 'events', 'event_date DESC, created_at DESC');
    $payments = fetchAll($pdo, 'payments', 'paid_at DESC');
    $notifications = fetchAll($pdo, 'notifications', 'created_at DESC');
    $logs = fetchAll($pdo, 'qr_logs', 'created_at DESC');
    $users = fetchAll($pdo, 'users', 'created_at ASC');

    $totalCollection = 0.0;
    foreach ($payments as $p) {
        $totalCollection += money($p['amount']);
    }

    $paidCount = 0;
    $unpaidCount = 0;
    foreach ($students as $s) {
        if ($s['status'] === 'Paid') $paidCount++;
        else $unpaidCount++;
    }

    return [
        'students' => $students,
        'events' => $events,
        'payments' => $payments,
        'notifications' => $notifications,
        'qrLogs' => $logs,
        'users' => array_map(function ($u) {
            unset($u['password_hash']);
            return $u;
        }, $users),
        'counter' => getCounter($pdo),
        'report' => [
            'totalStudents' => count($students),
            'totalCollection' => round($totalCollection, 2),
            'paidStudents' => $paidCount,
            'unpaidStudents' => $unpaidCount,
        ],
    ];
}

$pdo = pdo();
$method = $_SERVER['REQUEST_METHOD'];
$resource = strtolower(trim($_GET['resource'] ?? 'bootstrap'));
$action = strtolower(trim($_GET['action'] ?? ''));
$input = jsonInput();

try {
    if ($resource === 'bootstrap' && $method === 'GET') {
        respond(true, 'Bootstrap data loaded.', bootResponse($pdo));
    }

    if ($resource === 'auth') {
        if ($method !== 'POST') {
            respond(false, 'Invalid method.', [], 405);
        }

        $username = trim((string)($input['username'] ?? ''));
        $password = (string)($input['password'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(false, 'Invalid username or password.', [], 401);
        }

        unset($user['password_hash']);
        respond(true, 'Login successful.', ['user' => $user]);
    }

    if ($resource === 'students') {
        if ($method === 'GET') {
            $rows = array_map(fn($s) => studentSummary($pdo, $s), fetchAll($pdo, 'students'));
            respond(true, 'Students fetched.', ['students' => $rows]);
        }

        if ($method === 'POST') {
            $name = trim((string)($input['name'] ?? ''));
            $guardian = trim((string)($input['guardian'] ?? ''));
            $contact = trim((string)($input['contact'] ?? ''));
            $email = trim((string)($input['email'] ?? ''));
            $yearSection = trim((string)($input['yearSection'] ?? ''));
            $schoolYear = trim((string)($input['schoolYear'] ?? ''));
            $studentNo = trim((string)($input['studentNo'] ?? ''));

            if ($name === '' || $guardian === '' || $contact === '' || $yearSection === '' || $schoolYear === '') {
                respond(false, 'Missing required student fields.', [], 422);
            }

            if ($studentNo === '') {
                $studentNo = nextStudentNo($pdo);
            }

            $id = uid();
            $stmt = $pdo->prepare("INSERT INTO students (id, student_no, name, guardian, contact, email, year_section, school_year, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NULL)");
            $stmt->execute([$id, $studentNo, $name, $guardian, $contact, $email !== '' ? $email : null, $yearSection, $schoolYear]);

            $student = findStudentById($pdo, $id);
            respond(true, 'Student saved.', ['student' => studentSummary($pdo, $student)]);
        }

        if ($method === 'PUT' || $method === 'PATCH') {
            $id = trim((string)($input['id'] ?? ''));
            if ($id === '') respond(false, 'Student ID is required.', [], 422);

            $student = findStudentById($pdo, $id);
            if (!$student) respond(false, 'Student not found.', [], 404);

            $name = trim((string)($input['name'] ?? $student['name']));
            $guardian = trim((string)($input['guardian'] ?? $student['guardian']));
            $contact = trim((string)($input['contact'] ?? $student['contact']));
            $email = array_key_exists('email', $input) ? trim((string)$input['email']) : (string)$student['email'];
            $yearSection = trim((string)($input['yearSection'] ?? $student['year_section']));
            $schoolYear = trim((string)($input['schoolYear'] ?? $student['school_year']));
            $studentNo = trim((string)($input['studentNo'] ?? $student['student_no']));

            $stmt = $pdo->prepare("UPDATE students SET student_no = ?, name = ?, guardian = ?, contact = ?, email = ?, year_section = ?, school_year = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$studentNo, $name, $guardian, $contact, $email !== '' ? $email : null, $yearSection, $schoolYear, $id]);

            $updated = findStudentById($pdo, $id);
            respond(true, 'Student updated.', ['student' => studentSummary($pdo, $updated)]);
        }

        if ($method === 'DELETE') {
            $id = trim((string)($_GET['id'] ?? ($input['id'] ?? '')));
            if ($id === '') respond(false, 'Student ID is required.', [], 422);

            $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
            $stmt->execute([$id]);
            respond(true, 'Student deleted.');
        }
    }

    if ($resource === 'events') {
        if ($method === 'GET') {
            respond(true, 'Events fetched.', ['events' => fetchAll($pdo, 'events', 'event_date DESC, created_at DESC')]);
        }

        if ($method === 'POST') {
            $name = trim((string)($input['name'] ?? ''));
            $section = trim((string)($input['section'] ?? ''));
            $amount = money($input['amount'] ?? 0);
            $eventDate = trim((string)($input['date'] ?? $input['eventDate'] ?? ''));

            if ($name === '' || $section === '' || $eventDate === '' || $amount <= 0) {
                respond(false, 'Missing required event fields.', [], 422);
            }

            $id = uid();
            $stmt = $pdo->prepare("INSERT INTO events (id, name, section, amount, event_date, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$id, $name, $section, $amount, $eventDate]);

            respond(true, 'Event saved.', ['event' => ['id' => $id, 'name' => $name, 'section' => $section, 'amount' => $amount, 'date' => $eventDate]]);
        }

        if ($method === 'DELETE') {
            $id = trim((string)($_GET['id'] ?? ($input['id'] ?? '')));
            if ($id === '') respond(false, 'Event ID is required.', [], 422);

            $stmt = $pdo->prepare("DELETE FROM events WHERE id = ?");
            $stmt->execute([$id]);
            respond(true, 'Event deleted.');
        }
    }

    if ($resource === 'payments') {
        if ($method === 'GET') {
            respond(true, 'Payments fetched.', ['payments' => fetchAll($pdo, 'payments', 'paid_at DESC')]);
        }

        if ($method === 'POST') {
            $studentId = trim((string)($input['studentId'] ?? ''));
            $eventId = trim((string)($input['eventId'] ?? ''));
            $amount = money($input['amount'] ?? 0);
            $note = trim((string)($input['note'] ?? ''));
            $methodName = trim((string)($input['method'] ?? 'Cash'));
            $reference = trim((string)($input['reference'] ?? ''));

            $student = $studentId !== '' ? findStudentById($pdo, $studentId) : null;
            if (!$student && trim((string)($input['studentNo'] ?? '')) !== '') {
                $stmt = $pdo->prepare("SELECT * FROM students WHERE student_no = ? LIMIT 1");
                $stmt->execute([trim((string)$input['studentNo'])]);
                $student = $stmt->fetch() ?: null;
            }
            if (!$student) respond(false, 'Student not found.', [], 404);

            $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ? LIMIT 1");
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();
            if (!$event) respond(false, 'Event not found.', [], 404);
            if ($amount <= 0) respond(false, 'Invalid payment amount.', [], 422);

            $id = uid();
            $stmt = $pdo->prepare("INSERT INTO payments (id, student_id, student_no, student_name, event_id, event_name, section, amount, note, method, reference_no, paid_at, type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'payment')");
            $stmt->execute([
                $id,
                $student['id'],
                $student['student_no'],
                $student['name'],
                $event['id'],
                $event['name'],
                $event['section'],
                $amount,
                $note !== '' ? $note : null,
                $methodName !== '' ? $methodName : 'Cash',
                $reference !== '' ? $reference : null,
            ]);

            respond(true, 'Payment saved.', ['payment' => [
                'id' => $id,
                'studentId' => $student['id'],
                'studentNo' => $student['student_no'],
                'studentName' => $student['name'],
                'eventId' => $event['id'],
                'eventName' => $event['name'],
                'section' => $event['section'],
                'amount' => $amount,
                'note' => $note,
                'method' => $methodName,
                'reference' => $reference,
                'date' => date('Y-m-d H:i:s'),
            ]]);
        }
    }

    if ($resource === 'notifications') {
        if ($method === 'GET') {
            respond(true, 'Notifications fetched.', ['notifications' => fetchAll($pdo, 'notifications', 'created_at DESC')]);
        }

        if ($method === 'POST') {
            $studentId = trim((string)($input['studentId'] ?? ''));
            $studentNo = trim((string)($input['studentNo'] ?? '-'));
            $studentName = trim((string)($input['studentName'] ?? '-'));
            $type = trim((string)($input['type'] ?? 'Notice'));
            $message = trim((string)($input['message'] ?? ''));
            $status = trim((string)($input['status'] ?? 'unread'));

            if ($message === '') {
                respond(false, 'Message is required.', [], 422);
            }

            $stmt = $pdo->prepare("INSERT INTO notifications (id, student_id, student_no, student_name, type, message, status, created_at, read_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NULL)");
            $stmt->execute([uid(), $studentId !== '' ? $studentId : null, $studentNo, $studentName, $type, $message, $status]);
            respond(true, 'Notification saved.');
        }

        if ($method === 'PATCH') {
            $action = strtolower(trim((string)($input['action'] ?? '')));
            if ($action === 'markallread') {
                $pdo->exec("UPDATE notifications SET status = 'read', read_at = NOW() WHERE status <> 'read'");
                respond(true, 'All notifications marked as read.');
            }
            if ($action === 'clear') {
                $pdo->exec("DELETE FROM notifications");
                respond(true, 'Notifications cleared.');
            }
        }
    }

    if ($resource === 'logs' || $resource === 'qrl logs' || $resource === 'qrlogs') {
        if ($method === 'GET') {
            respond(true, 'QR logs fetched.', ['qrLogs' => fetchAll($pdo, 'qr_logs', 'created_at DESC')]);
        }

        if ($method === 'POST') {
            $studentId = trim((string)($input['studentId'] ?? ''));
            $studentNo = trim((string)($input['studentNo'] ?? '-'));
            $studentName = trim((string)($input['studentName'] ?? 'Invalid QR'));
            $scannerType = trim((string)($input['scannerType'] ?? 'Public Scanner'));
            $role = trim((string)($input['role'] ?? 'Guest'));
            $decodedText = trim((string)($input['decodedText'] ?? ''));
            $valid = !empty($input['valid']) ? 1 : 0;

            $stmt = $pdo->prepare("INSERT INTO qr_logs (id, student_id, student_no, student_name, scanner_type, role, decoded_text, valid, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([uid(), $studentId !== '' ? $studentId : null, $studentNo, $studentName, $scannerType, $role, $decodedText !== '' ? $decodedText : null, $valid]);
            respond(true, 'QR log saved.');
        }

        if ($method === 'PATCH' || $method === 'DELETE') {
            $action = strtolower(trim((string)($input['action'] ?? ($_GET['action'] ?? ''))));
            if ($action === 'clear') {
                $pdo->exec("DELETE FROM qr_logs");
                respond(true, 'QR logs cleared.');
            }
        }
    }

    if ($resource === 'users') {
        if ($method === 'GET') {
            $rows = fetchAll($pdo, 'users', 'created_at ASC');
            foreach ($rows as &$row) unset($row['password_hash']);
            respond(true, 'Users fetched.', ['users' => $rows]);
        }

        if ($method === 'POST') {
            $username = trim((string)($input['username'] ?? ''));
            $password = (string)($input['password'] ?? '');
            $role = trim((string)($input['role'] ?? 'User'));
            $name = trim((string)($input['name'] ?? ''));

            if ($username === '' || $password === '' || $name === '') {
                respond(false, 'Missing required user fields.', [], 422);
            }

            $stmt = $pdo->prepare("INSERT INTO users (id, username, password_hash, role, name) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([uid(), $username, password_hash($password, PASSWORD_DEFAULT), $role, $name]);
            respond(true, 'User saved.');
        }
    }

    if ($resource === 'meta') {
        if ($method === 'GET') {
            respond(true, 'Meta fetched.', ['counter' => getCounter($pdo)]);
        }
        if ($method === 'PATCH' || $method === 'POST') {
            $counter = (int)($input['counter'] ?? getCounter($pdo));
            setCounter($pdo, $counter);
            respond(true, 'Meta updated.', ['counter' => $counter]);
        }
    }

    respond(false, 'Unknown resource or method.', [], 404);
} catch (Throwable $e) {
    respond(false, 'Server error: ' . $e->getMessage(), [], 500);
}
