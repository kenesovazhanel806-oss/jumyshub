<?php
require __DIR__ . '/includes/init.php';

// Read — бір вакансияны id бойынша көрсету
$id = int_param($_GET, 'id');
$job = $id !== null ? find_vacancy($id) : null;

if (!$job) {
    http_response_code(404);
}

$user = current_user();
$isOwner = $job && $user && (int) $job['owner_id'] === (int) $user['id'];

// Пікірлер
$reviews = [];
$myReview = null;
$reviewErrors = [];
if ($job) {
    $stmt = db()->prepare('SELECT r.rating, r.text, r.created_at, r.user_id, u.name
                           FROM reviews r JOIN users u ON u.id = r.user_id
                           WHERE r.vacancy_id = ? ORDER BY r.created_at DESC, r.id DESC LIMIT 50');
    $stmt->execute([$job['id']]);
    $reviews = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT COUNT(*) AS total, AVG(rating) AS average FROM reviews WHERE vacancy_id = ?');
    $stmt->execute([$job['id']]);
    $reviewStats = $stmt->fetch();

    if ($user) {
        $stmt = db()->prepare('SELECT rating, text FROM reviews WHERE vacancy_id = ? AND user_id = ?');
        $stmt->execute([$job['id'], $user['id']]);
        $myReview = $stmt->fetch() ?: null;
    }
    $reviewValues = $myReview ?? ['rating' => '', 'text' => ''];

    // Қате болса, бұрын жазған мәтінін қайта көрсету
    $old = $_SESSION['review_old'] ?? null;
    unset($_SESSION['review_old']);
    if ($old && $old['vacancy_id'] === (int) $job['id']) {
        $reviewValues = $old['data'];
        $reviewErrors = $old['errors'];
    }
}

$pageTitle = ($job ? $job['title'] : 'Вакансия табылмады') . ' — JumysHub';
$activePage = 'catalog';

include __DIR__ . '/includes/header.php';
?>
  <main>
    <div class="container section">
      <a href="catalog.php" class="back-link">← Барлық вакансиялар</a>

      <?php if (!$job): ?>
        <div class="panel empty-panel">
          <h1>Вакансия табылмады 😔</h1>
          <p>Ол жойылған немесе сілтеме қате болуы мүмкін.</p>
          <a href="catalog.php" class="btn">Вакансиялар тізіміне өту</a>
        </div>
      <?php else: ?>
        <article class="panel job-detail">
          <div class="job-detail-head">
            <div class="job-cover big" style="background:<?= e(category_color($job['category'])) ?>"><?= e(mb_substr($job['company'], 0, 1)) ?></div>
            <div>
              <span class="tag"><?= e($job['category']) ?></span>
              <h1><?= e($job['title']) ?></h1>
              <p class="job-author"><?= e($job['company']) ?> · <?= e($job['city']) ?> · <?= e($job['work_format']) ?></p>
            </div>
          </div>

          <div class="job-facts">
            <div><span>Жалақы</span><strong><?= e(format_salary($job['salary'])) ?></strong></div>
            <div><span>Қала</span><strong><?= e($job['city']) ?></strong></div>
            <div><span>Формат</span><strong><?= e($job['work_format']) ?></strong></div>
            <div><span>Жарияланды</span><strong><?= e(time_ago($job['created_at'])) ?></strong></div>
          </div>

          <h2>Сипаттама және талаптар</h2>
          <p class="job-description"><?= nl2br(e($job['description'])) ?></p>

          <div class="panel-actions">
            <?php if ($isOwner): ?>
              <a href="vacancy_form.php?id=<?= (int) $job['id'] ?>" class="btn">Өңдеу</a>
              <form action="vacancy_delete.php" method="post" class="inline-form delete-form" data-confirm="Бұл вакансияны жою керек пе?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $job['id'] ?>">
                <button type="submit" class="btn btn-danger">Жою</button>
              </form>
            <?php elseif (!$user): ?>
              <a href="login.php?next=<?= urlencode('job.php?id=' . (int) $job['id']) ?>" class="btn">Өтініш беру үшін кіріңіз</a>
            <?php endif; ?>
            <button type="button" class="btn btn-outline fav-btn" data-id="<?= (int) $job['id'] ?>">🤍</button>
          </div>
        </article>

        <section class="panel reviews" id="reviews">
          <h2>Пікірлер</h2>
          <?php if ($reviews): ?>
            <p class="review-summary"><span class="stars"><?= e(stars(round((float) $reviewStats['average']))) ?></span> <?= e(number_format((float) $reviewStats['average'], 1, ',', '')) ?> · <?= (int) $reviewStats['total'] ?> пікір</p>
          <?php else: ?>
            <p class="muted">Әзірге пікір жоқ.</p>
          <?php endif; ?>

          <?php foreach ($reviews as $review): ?>
            <div class="review">
              <p><strong><?= e($review['name']) ?></strong> <span class="stars"><?= e(stars($review['rating'])) ?></span> <span class="muted"><?= e(time_ago($review['created_at'])) ?></span></p>
              <p class="review-text"><?= nl2br(e($review['text'])) ?></p>
            </div>
          <?php endforeach; ?>

          <?php if ($user && $user['role'] === 'seeker'): ?>
            <h3><?= $myReview ? 'Пікіріңізді өзгерту' : 'Пікір қалдыру' ?></h3>
            <form action="review.php" method="post" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="vacancy_id" value="<?= (int) $job['id'] ?>">
              <div class="form-group">
                <label for="rating">Баға</label>
                <select id="rating" name="rating" class="<?= invalid_class($reviewErrors, 'rating') ?>">
                  <option value="">Таңдаңыз</option>
                  <?php for ($i = 5; $i >= 1; $i--): ?>
                    <option value="<?= $i ?>" <?= (string) $reviewValues['rating'] === (string) $i ? 'selected' : '' ?>><?= e(stars($i)) ?></option>
                  <?php endfor; ?>
                </select>
                <p class="error-text"><?= field_error($reviewErrors, 'rating') ?></p>
              </div>
              <div class="form-group">
                <label for="text">Пікір</label>
                <textarea id="text" name="text" rows="4" maxlength="1000" class="<?= invalid_class($reviewErrors, 'text') ?>"><?= e($reviewValues['text']) ?></textarea>
                <p class="error-text"><?= field_error($reviewErrors, 'text') ?></p>
              </div>
              <button type="submit" class="btn">Сақтау</button>
            </form>
            <?php if ($myReview): ?>
              <form action="review.php" method="post" class="delete-form" data-confirm="Пікірді жою керек пе?">
                <?= csrf_field() ?>
                <input type="hidden" name="vacancy_id" value="<?= (int) $job['id'] ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="btn btn-danger">Пікірді жою</button>
              </form>
            <?php endif; ?>
          <?php elseif (!$user): ?>
            <p><a href="login.php?next=<?= urlencode('job.php?id=' . (int) $job['id']) ?>">Кіріп, пікір қалдырыңыз</a></p>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </div>
  </main>

<?php include __DIR__ . '/includes/footer.php'; ?>
