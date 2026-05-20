-- ============================================================
-- CityRide — База даних для сервісу замовлення перевезень
-- Виконав: Мішин Михайло Денисович, ТВ-42
-- ============================================================

CREATE DATABASE IF NOT EXISTS cityride_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE cityride_db;

-- ----------------------------------------------------------
-- Таблиця: users — зареєстровані користувачі
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id            INT          NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    phone         VARCHAR(20)  DEFAULT NULL,
    email         VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    avatar_url    VARCHAR(300) DEFAULT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                               ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------
-- Таблиця: sessions — токени авторизації
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
    id         INT          NOT NULL AUTO_INCREMENT,
    user_id    INT          NOT NULL,
    token      VARCHAR(64)  NOT NULL UNIQUE,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_token (token),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------
-- Таблиця: drivers — водії сервісу
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS drivers (
    id           INT           NOT NULL AUTO_INCREMENT,
    name         VARCHAR(100)  NOT NULL,
    phone        VARCHAR(20)   NOT NULL,
    car_model    VARCHAR(100)  NOT NULL,
    car_plate    VARCHAR(20)   NOT NULL,
    tariff       ENUM('Економ','Комфорт','Бізнес','Вантаж') NOT NULL DEFAULT 'Економ',
    rating       DECIMAL(2,1)  NOT NULL DEFAULT 5.0,
    status       ENUM('available','busy','offline') NOT NULL DEFAULT 'available',
    lat          DECIMAL(10,7) DEFAULT 50.4501000,
    lng          DECIMAL(10,7) DEFAULT 30.5234000,
    eta_minutes  TINYINT       DEFAULT 5,
    created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------
-- Таблиця: rides — замовлення поїздок
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS rides (
    id           INT            NOT NULL AUTO_INCREMENT,
    user_id      INT            NOT NULL,
    driver_id    INT            DEFAULT NULL,
    from_address VARCHAR(300)   NOT NULL,
    to_address   VARCHAR(300)   NOT NULL,
    tariff       ENUM('Економ','Комфорт','Бізнес','Вантаж') NOT NULL DEFAULT 'Економ',
    price        DECIMAL(8,2)   NOT NULL DEFAULT 0.00,
    status       ENUM('searching','accepted','in_progress','done','cancelled')
                                NOT NULL DEFAULT 'searching',
    eta_minutes  TINYINT        DEFAULT NULL,
    created_at   DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at   DATETIME       DEFAULT NULL,
    finished_at  DATETIME       DEFAULT NULL,
    PRIMARY KEY (id),
    INDEX idx_user (user_id),
    INDEX idx_driver (driver_id),
    INDEX idx_status (status),
    FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------
-- Таблиця: reviews — оцінки поїздок
-- ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS reviews (
    id         INT     NOT NULL AUTO_INCREMENT,
    ride_id    INT     NOT NULL UNIQUE,
    user_id    INT     NOT NULL,
    driver_id  INT     NOT NULL,
    rating     TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    comment    TEXT    DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (ride_id)   REFERENCES rides(id)   ON DELETE CASCADE,
    FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
    FOREIGN KEY (driver_id) REFERENCES drivers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ----------------------------------------------------------
-- Тестові дані
-- ----------------------------------------------------------

-- Демонстраційний користувач (пароль: demo123)
INSERT INTO users (name, phone, email, password_hash) VALUES
('Демо Користувач', '+380990000000', 'demo@cityride.ua',
 '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Водії
INSERT INTO drivers (name, phone, car_model, car_plate, tariff, rating, status, eta_minutes) VALUES
('Олег Ткаченко',  '+380671234567', 'Toyota Camry 2022',    'АА 1234 КК', 'Комфорт', 4.9, 'available', 2),
('Іван Марченко',  '+380501234567', 'Honda Civic 2021',     'КА 5678 НН', 'Економ',  4.8, 'available', 4),
('Андрій Сидоренко','+380631234567','Skoda Octavia 2023',   'АЕ 9012 РР', 'Комфорт', 5.0, 'available', 3),
('Юрій Василенко', '+380991234567', 'VW Passat 2020',       'АВ 3456 СС', 'Економ',  4.7, 'available', 6),
('Олексій Петренко','+380731234567','Mercedes E-Class 2022','КВ 7890 АА', 'Бізнес',  4.9, 'available', 5),
('Сергій Коваль',  '+380661234567', 'Ford Transit 2021',    'АА 2345 МН', 'Вантаж',  4.6, 'available', 7);

-- Тестові поїздки
INSERT INTO rides (user_id, driver_id, from_address, to_address, tariff, price, status, created_at) VALUES
(1, 1, 'вул. Хрещатик, 1', 'вул. Шевченка, 22', 'Комфорт', 145.00, 'done', '2025-05-18 10:30:00'),
(1, 2, 'пр. Перемоги, 37', 'вул. Горького, 15',  'Економ',   87.00, 'done', '2025-05-17 14:15:00'),
(1, 3, 'вул. Паркова, 5',  'вул. Хрещатик, 14',  'Комфорт', 112.00, 'done', '2025-05-16 09:00:00');
