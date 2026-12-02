-- 14-апта: бар дерекқорды жаңарту (деректер өшпейді, XAMPP MariaDB)
USE jumyshub;

ALTER TABLE resumes
  ADD COLUMN IF NOT EXISTS file_name VARCHAR(40) NULL AFTER experience,
  ADD COLUMN IF NOT EXISTS file_original VARCHAR(150) NULL AFTER file_name;

-- Вакансияға пікірлер: бір адам бір вакансияға бір пікір жазады
CREATE TABLE IF NOT EXISTS reviews (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vacancy_id INT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  rating     TINYINT UNSIGNED NOT NULL,
  text       VARCHAR(1000) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reviews_vacancy_user (vacancy_id, user_id),
  CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
  CONSTRAINT fk_reviews_vacancy FOREIGN KEY (vacancy_id) REFERENCES vacancies(id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user    FOREIGN KEY (user_id)    REFERENCES users(id)     ON DELETE CASCADE
) ENGINE=InnoDB;

-- Сәтсіз кіру әрекеттері: құпиясөзді көп рет теріп көруден қорғау
CREATE TABLE IF NOT EXISTS login_attempts (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email      VARCHAR(150) NOT NULL,
  ip         VARCHAR(45)  NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_attempts_ip_time (ip, created_at)
) ENGINE=InnoDB;
