-- XP, 4 tier, reaksi, dan gambar di chat. Jalankan SEKALI setelah migrasi chat.
-- Tier lama (reguler/aktif) diganti; semua anggota mulai dari bronze (XP 0).
ALTER TABLE users MODIFY tier VARCHAR(10) NOT NULL DEFAULT 'bronze';
UPDATE users SET tier = 'bronze';

CREATE TABLE user_xp (
  user_id    INT UNSIGNED PRIMARY KEY,
  xp         INT UNSIGNED NOT NULL DEFAULT 0,
  today      DATE NULL,
  today_xp   INT UNSIGNED NOT NULL DEFAULT 0,
  last_award DATETIME NULL,
  name_color VARCHAR(10) NOT NULL DEFAULT 'default',
  card_theme VARCHAR(10) NOT NULL DEFAULT 'blue',
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE messages ADD COLUMN image VARCHAR(64) NULL AFTER body;

CREATE TABLE message_reactions (
  message_id BIGINT UNSIGNED NOT NULL,
  user_id    INT UNSIGNED NOT NULL,
  emoji      VARCHAR(10) NOT NULL,
  PRIMARY KEY (message_id, user_id),
  FOREIGN KEY (message_id) REFERENCES messages(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
