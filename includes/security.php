<?php
// 14-апта: қауіпсіздікке арналған функциялар

// Қорғаныс тақырыптары: браузерге не істеуге болмайтынын айтады
function send_security_headers(): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');          // файл түрін браузер өзінше болжамайды
    header('X-Frame-Options: DENY');                    // сайтты бөтен бетке кіріктіруге болмайды
    header('Referrer-Policy: same-origin');
    // Тек өз сайтымыздың скрипттері іске қосылады: XSS-ке қарсы екінші қорғаныс
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
}

// ===== Құпиясөзді көп рет теріп көруден қорғау =====
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_MAX_PER_IP = 20;
const LOGIN_LOCK_MINUTES = 15;

function login_is_locked(string $email): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(email = ?), 0) AS by_email
                           FROM login_attempts
                           WHERE ip = ? AND created_at > NOW() - INTERVAL ' . LOGIN_LOCK_MINUTES . ' MINUTE');
    $stmt->execute([$email, client_ip()]);
    $row = $stmt->fetch();
    return (int) $row['by_email'] >= LOGIN_MAX_ATTEMPTS || (int) $row['total'] >= LOGIN_MAX_PER_IP;
}

function record_failed_login(string $email): void
{
    db()->exec('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
    $stmt = db()->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)');
    $stmt->execute([$email, client_ip()]);
}

function clear_failed_logins(string $email): void
{
    $stmt = db()->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?');
    $stmt->execute([$email, client_ip()]);
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

// ===== Файл жүктеу: тек PDF, 2 МБ-қа дейін =====
const RESUME_MAX_BYTES = 2 * 1024 * 1024;

function resume_upload_dir(): string
{
    return __DIR__ . '/../uploads/resumes';
}

// Файл таңдалды ма
function has_upload(string $field): bool
{
    return isset($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

// Файлды тексереді. Қате болса — мәтінін, дұрыс болса — null қайтарады.
function validate_pdf_upload(array $file): ?string
{
    // Бір өріске бірнеше файл жіберілсе, мәндер массив болады
    if (!is_int($file['error'] ?? null) || !is_string($file['tmp_name'] ?? null) || !is_string($file['name'] ?? null)) {
        return 'Тек бір файл жүктеңіз';
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return 'Файл 2 МБ-тан аспауы керек';
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'Файл жүктелмеді, қайталап көріңіз';
    }
    $size = filesize($file['tmp_name']);
    if ($size > RESUME_MAX_BYTES) {
        return 'Файл 2 МБ-тан аспауы керек';
    }
    if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'pdf') {
        return 'Тек PDF файл жүктеуге болады';
    }
    // Атауына сенбейміз: файлдың ішін тексереміз
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $start = (string) file_get_contents($file['tmp_name'], false, null, 0, 5);
    if ($mime !== 'application/pdf' || $start !== '%PDF-') {
        return 'Бұл нағыз PDF файл емес';
    }
    return null;
}

// Файлды кездейсоқ атаумен сақтап, сол атауды қайтарады
function store_resume_pdf(array $file): ?string
{
    $name = bin2hex(random_bytes(16)) . '.pdf';
    return move_uploaded_file($file['tmp_name'], resume_upload_dir() . '/' . $name) ? $name : null;
}

// Атау біз берген үлгіге сай болса ғана файл жолын қайтарады (../ арқылы бөтен файл ашудан қорғау)
function resume_file_path(?string $name): ?string
{
    if ($name === null || !preg_match('/^[a-f0-9]{32}\.pdf$/', $name)) {
        return null;
    }
    $path = resume_upload_dir() . '/' . $name;
    return is_file($path) ? $path : null;
}

function delete_resume_file(?string $name): void
{
    $path = resume_file_path($name);
    if ($path !== null) {
        unlink($path);
    }
}

// Пайдаланушыға көрсетілетін файл атауын тазалау
function clean_file_name(string $name): string
{
    $name = preg_replace('/[\x00-\x1F\x7F\/\\\\"]/u', '', $name) ?? '';
    return $name === '' ? 'resume.pdf' : mb_substr($name, -120);
}
