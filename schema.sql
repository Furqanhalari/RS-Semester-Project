CREATE DATABASE IF NOT EXISTS news_recommender CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE news_recommender;

-- Users
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(180) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Articles
CREATE TABLE IF NOT EXISTS articles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  body MEDIUMTEXT,
  source VARCHAR(160),
  hero_image_url VARCHAR(400),
  published_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FULLTEXT KEY ft_body (title, body)
);

-- User interactions
CREATE TABLE IF NOT EXISTS user_likes (
  user_id INT NOT NULL,
  article_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, article_id),
  CONSTRAINT fk_like_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_like_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_views (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  article_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_view_user (user_id),
  CONSTRAINT fk_view_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_view_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_ratings (
  user_id INT NOT NULL,
  article_id INT NOT NULL,
  rating TINYINT NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, article_id),
  CONSTRAINT fk_rating_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rating_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS user_clicks (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  article_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_click_user_time (user_id, created_at),
  CONSTRAINT fk_click_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_click_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

-- TF-IDF store: sparse representation
CREATE TABLE IF NOT EXISTS article_tfidf (
  term VARCHAR(120) NOT NULL,
  article_id INT NOT NULL,
  weight DOUBLE NOT NULL,
  PRIMARY KEY (term, article_id),
  INDEX idx_article_term (article_id, weight DESC),
  CONSTRAINT fk_tfidf_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

-- Sample seed data (small)
INSERT INTO articles (id, title, body, source, hero_image_url, published_at) VALUES
  (1, 'AI Breakthroughs in 2025', 'New compact models power edge devices and smarter assistants.', 'TechWire', 'https://images.unsplash.com/photo-1526378722484-cc5c7100f869', DATE_SUB(NOW(), INTERVAL 1 DAY)),
  (2, 'Climate Tech Hits New Milestones', 'Carbon capture and direct air solutions see cost drops this quarter.', 'EarthNow', 'https://images.unsplash.com/photo-1469474968028-56623f02e42e', DATE_SUB(NOW(), INTERVAL 2 DAY)),
  (3, 'Retail Investors Eye Green Energy', 'Clean funds report record inflows as policies boost renewables.', 'MarketDaily', 'https://images.unsplash.com/photo-1454165205744-3b78555e5572', DATE_SUB(NOW(), INTERVAL 3 DAY)),
  (4, 'Indie Games Go Mainstream', 'Cozy titles dominate charts as player tastes diversify.', 'PlayBeat', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e', DATE_SUB(NOW(), INTERVAL 4 DAY)),
  (5, 'Space Tourism Ramps Up', 'Private launches surge while costs steadily decline.', 'Orbital', 'https://images.unsplash.com/photo-1446776811953-b23d57bd21aa', DATE_SUB(NOW(), INTERVAL 5 DAY)),
  (6, 'Wearables for Heart Health', 'Continuous cardiac monitoring catches early warning signs.', 'Healthline', 'https://images.unsplash.com/photo-1505751172876-fa1923c5c528', DATE_SUB(NOW(), INTERVAL 6 DAY));

-- Optional starter likes (remove in prod)
INSERT INTO users (id, name, email, password_hash) VALUES
  (1, 'Demo User', 'demo@example.com', '$2y$10$abcdefghijklmnopqrstuv'); -- placeholder hash

INSERT INTO user_likes (user_id, article_id) VALUES (1, 1), (1, 3);

-- Note: run scripts/build_tfidf.py to populate article_tfidf for real recommendations.

