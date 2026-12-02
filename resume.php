<?php
require __DIR__ . '/includes/init.php';

// Жабық бет: тек жұмыс іздеуші
$user = require_role('seeker');

$pageTitle = 'Резюме — JumysHub';
$activePage = 'resume';
$errors = [];

// Пайдаланушының бар резюмесін алу
$stmt = db()->prepare('SELECT * FROM resumes WHERE user_id = ?');
$stmt->execute([$user['id']]);
$resume = $stmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Файл тым үлкен болса, PHP форманы түгел босатып тастайды
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        set_flash('error', 'Файл тым үлкен. Ең көбі — 2 МБ.');
        redirect('resume.php');
    }
    verify_csrf();

    // Delete — резюмені жою
    if (($_POST['action'] ?? '') === 'delete') {
        $stmt = db()->prepare('DELETE FROM resumes WHERE user_id = ?');
        $stmt->execute([$user['id']]);
        delete_resume_file($resume['file_name'] ?? null);
        set_flash('success', 'Резюме жойылды.');
        redirect('resume.php');
    }

    $data = [
        'fullname' => input($_POST, 'fullname'),
        'position' => input($_POST, 'position'),
        'phone' => input($_POST, 'phone'),
        'experience' => input($_POST, 'experience'),
    ];
    $errors = validate_resume($data);

    // Қосымша PDF файлды тексеру
    $newFile = has_upload('file');
    if ($newFile && ($fileError = validate_pdf_upload($_FILES['file'])) !== null) {
        $errors['file'] = $fileError;
    }

    $oldFile = $resume['file_name'] ?? null;
    $fileName = $oldFile;
    $fileOriginal = $resume['file_original'] ?? null;
    if (!$errors && $newFile) {
        $fileName = store_resume_pdf($_FILES['file']);
        $fileOriginal = clean_file_name($_FILES['file']['name']);
        if ($fileName === null) {
            $errors['file'] = 'Файл сақталмады, қайталап көріңіз';
        }
    } elseif (!$errors && isset($_POST['remove_file'])) {
        $fileName = $fileOriginal = null;
    }

    if (!$errors) {
        if ($resume) {
            // Update — бар резюмені жаңарту
            $stmt = db()->prepare('UPDATE resumes SET full_name = ?, position = ?, phone = ?, experience = ?, file_name = ?, file_original = ? WHERE user_id = ?');
            $stmt->execute([$data['fullname'], $data['position'], $data['phone'], $data['experience'], $fileName, $fileOriginal, $user['id']]);
            set_flash('success', 'Резюме жаңартылды.');
        } else {
            // Create — жаңа резюме қосу
            $stmt = db()->prepare('INSERT INTO resumes (user_id, full_name, position, phone, experience, file_name, file_original) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$user['id'], $data['fullname'], $data['position'], $data['phone'], $data['experience'], $fileName, $fileOriginal]);
            set_flash('success', 'Резюме сақталды.');
        }
        // Ескі файл енді керек емес
        if ($oldFile !== $fileName) {
            delete_resume_file($oldFile);
        }
        redirect('profile.php');
    }
}

// Форма мәндері: POST қатесі болса — енгізілгені, әйтпесе — дерекқордағысы
$values = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ['fullname' => input($_POST, 'fullname'), 'position' => input($_POST, 'position'), 'phone' => input($_POST, 'phone'), 'experience' => input($_POST, 'experience')]
    : ['fullname' => $resume['full_name'] ?? $user['name'], 'position' => $resume['position'] ?? '', 'phone' => $resume['phone'] ?? '', 'experience' => $resume['experience'] ?? ''];

include __DIR__ . '/includes/header.php';
?>
  <main class="auth-page">
    <div class="auth-card">
      <h1><?= $resume ? 'Резюмені өңдеу' : 'Резюме жасау' ?></h1>
      <p class="subtitle">Өзіңіз туралы негізгі ақпаратты толтырыңыз</p>

      <?php if ($errors): ?>
        <div class="message error">Қателерді түзетіңіз</div>
      <?php endif; ?>

      <form action="resume.php" method="post" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="fullname">Аты-жөні</label>
          <input type="text" id="fullname" name="fullname" value="<?= e($values['fullname']) ?>" class="<?= invalid_class($errors, 'fullname') ?>" placeholder="Аты-жөніңіз" maxlength="100">
          <p class="error-text"><?= field_error($errors, 'fullname') ?></p>
        </div>
        <div class="form-group">
          <label for="position">Қалаған лауазым</label>
          <input type="text" id="position" name="position" value="<?= e($values['position']) ?>" class="<?= invalid_class($errors, 'position') ?>" placeholder="Мысалы: Frontend әзірлеуші" maxlength="150">
          <p class="error-text"><?= field_error($errors, 'position') ?></p>
        </div>
        <div class="form-group">
          <label for="phone">Телефон</label>
          <input type="tel" id="phone" name="phone" value="<?= e($values['phone']) ?>" class="<?= invalid_class($errors, 'phone') ?>" placeholder="+7 700 000 00 00" maxlength="30">
          <p class="error-text"><?= field_error($errors, 'phone') ?></p>
        </div>
        <div class="form-group">
          <label for="experience">Тәжірибе және дағдылар</label>
          <textarea id="experience" name="experience" rows="5" class="<?= invalid_class($errors, 'experience') ?>" placeholder="Жұмыс тәжірибеңіз бен дағдыларыңыз"><?= e($values['experience']) ?></textarea>
          <p class="error-text"><?= field_error($errors, 'experience') ?></p>
        </div>
        <div class="form-group">
          <label for="file">Резюме файлы (PDF, 2 МБ-қа дейін)</label>
          <?php if (!empty($resume['file_name'])): ?>
            <p class="file-current">📎 <a href="download.php"><?= e($resume['file_original']) ?></a></p>
            <label class="check-label"><input type="checkbox" name="remove_file" value="1"> Файлды алып тастау</label>
          <?php endif; ?>
          <input type="file" id="file" name="file" accept="application/pdf,.pdf" class="<?= invalid_class($errors, 'file') ?>">
          <p class="error-text"><?= field_error($errors, 'file') ?></p>
        </div>
        <button type="submit" class="btn btn-block"><?= $resume ? 'Өзгерістерді сақтау' : 'Резюмені сақтау' ?></button>
      </form>

      <?php if ($resume): ?>
        <form action="resume.php" method="post" class="delete-form" data-confirm="Резюмені шынымен жою керек пе?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <button type="submit" class="btn btn-danger btn-block">Резюмені жою</button>
        </form>
      <?php endif; ?>
    </div>
  </main>

<?php include __DIR__ . '/includes/footer.php'; ?>
