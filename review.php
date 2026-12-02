<?php
require __DIR__ . '/includes/init.php';

// Пікірді тек жұмыс іздеуші қалдырады, өзгертеді және жояды
$user = require_role('seeker');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('catalog.php');
}
verify_csrf();

$id = int_param($_POST, 'vacancy_id');
$vacancy = $id !== null ? find_vacancy($id) : null;
if (!$vacancy) {
    set_flash('error', 'Вакансия табылмады.');
    redirect('catalog.php');
}
$back = 'job.php?id=' . (int) $vacancy['id'] . '#reviews';

if (input($_POST, 'action') === 'delete') {
    // user_id шарты бөтен пікірді жоюға жол бермейді
    $stmt = db()->prepare('DELETE FROM reviews WHERE vacancy_id = ? AND user_id = ?');
    $stmt->execute([$vacancy['id'], $user['id']]);
    set_flash('success', 'Пікір жойылды.');
    redirect($back);
}

$data = ['rating' => input($_POST, 'rating'), 'text' => input($_POST, 'text')];
$errors = validate_review($data);
if ($errors) {
    // Жазған мәтіні жоғалмауы үшін бір рет сақтаймыз
    $_SESSION['review_old'] = ['vacancy_id' => (int) $vacancy['id'], 'data' => $data, 'errors' => $errors];
    redirect($back);
}

// Бір адам бір вакансияға бір пікір жазады: екінші рет жазса, ескісі жаңарады
$stmt = db()->prepare('INSERT INTO reviews (vacancy_id, user_id, rating, text) VALUES (?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE rating = VALUES(rating), text = VALUES(text), created_at = NOW()');
$stmt->execute([$vacancy['id'], $user['id'], (int) $data['rating'], $data['text']]);
set_flash('success', 'Пікіріңіз сақталды.');
redirect($back);
