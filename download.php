<?php
require __DIR__ . '/includes/init.php';

// Резюме файлын тек оның иесі жүктей алады
$user = require_role('seeker');

$stmt = db()->prepare('SELECT file_name, file_original FROM resumes WHERE user_id = ?');
$stmt->execute([$user['id']]);
$resume = $stmt->fetch();
$path = $resume ? resume_file_path($resume['file_name']) : null;

if ($path === null) {
    set_flash('error', 'Файл табылмады.');
    redirect('profile.php');
}

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
// attachment: файл сайт ішінде ашылмайды, тек жүктеледі
header("Content-Disposition: attachment; filename=\"resume.pdf\"; filename*=UTF-8''" . rawurlencode((string) $resume['file_original']));
header('Cache-Control: private, no-store');
readfile($path);
