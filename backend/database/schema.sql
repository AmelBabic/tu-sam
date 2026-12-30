CREATE DATABASE IF NOT EXISTS tusam
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tusam;


DROP TABLE IF EXISTS messages;
DROP TABLE IF EXISTS waves;
DROP TABLE IF EXISTS presence;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS venues;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  ime           VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  interesi      VARCHAR(255),
  bio           TEXT,
  api_token     VARCHAR(64) UNIQUE,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE venues (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  naziv       VARCHAR(150) NOT NULL,
  opis        TEXT,
  adresa      VARCHAR(200),
  grad        VARCHAR(100) NOT NULL,
  lat         DECIMAL(10,7) NOT NULL,
  lng         DECIMAL(10,7) NOT NULL,
  osm_id      BIGINT NULL UNIQUE,
  created_by  INT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (lat, lng),
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE events (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  created_by  INT NOT NULL,
  venue_id    INT NOT NULL,
  naziv       VARCHAR(150) NOT NULL,
  opis        TEXT,
  prostorija  VARCHAR(100),
  qr_token    VARCHAR(64) NOT NULL UNIQUE,
  kod         CHAR(7) NOT NULL UNIQUE,
  pocetak     DATETIME NOT NULL,
  kraj        DATETIME NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (venue_id)   REFERENCES venues(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE presence (
  user_id     INT NOT NULL,
  event_id    INT NOT NULL,
  joined_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at  DATETIME NOT NULL,
  PRIMARY KEY (user_id, event_id),
  FOREIGN KEY (user_id)  REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE waves (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  from_user     INT NOT NULL,
  to_user       INT NOT NULL,
  event_id      INT,
  status        ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  responded_at  DATETIME NULL,
  UNIQUE (from_user, to_user),
  CHECK (from_user <> to_user),
  FOREIGN KEY (from_user) REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (to_user)   REFERENCES users(id)  ON DELETE CASCADE,
  FOREIGN KEY (event_id)  REFERENCES events(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE messages (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  wave_id     INT NOT NULL,
  sender_id   INT NOT NULL,
  sadrzaj     TEXT NOT NULL,
  nonce       VARCHAR(64) NULL,
  sent_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX (wave_id, sent_at),
  FOREIGN KEY (wave_id)   REFERENCES waves(id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
