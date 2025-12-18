-- Collaborative Filtering Schema Extensions
-- Run after main schema.sql

USE news_recommender;

-- User-User Similarity Matrix (precomputed)
CREATE TABLE IF NOT EXISTS user_similarity (
    user_a INT NOT NULL,
    user_b INT NOT NULL,
    similarity DOUBLE NOT NULL,
    method ENUM('cosine', 'pearson') DEFAULT 'cosine',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_a, user_b, method),
    INDEX idx_user_a_sim (user_a, similarity DESC),
    CONSTRAINT fk_sim_user_a FOREIGN KEY (user_a) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sim_user_b FOREIGN KEY (user_b) REFERENCES users(id) ON DELETE CASCADE
);

-- Item-Item Similarity Matrix (precomputed)
CREATE TABLE IF NOT EXISTS item_similarity (
    article_a INT NOT NULL,
    article_b INT NOT NULL,
    similarity DOUBLE NOT NULL,
    method ENUM('cosine', 'jaccard', 'content') DEFAULT 'cosine',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (article_a, article_b, method),
    INDEX idx_article_a_sim (article_a, similarity DESC),
    CONSTRAINT fk_sim_article_a FOREIGN KEY (article_a) REFERENCES articles(id) ON DELETE CASCADE,
    CONSTRAINT fk_sim_article_b FOREIGN KEY (article_b) REFERENCES articles(id) ON DELETE CASCADE
);

-- User ratings table (implicit from likes, explicit if you add ratings later)
CREATE TABLE IF NOT EXISTS user_ratings (
    user_id INT NOT NULL,
    article_id INT NOT NULL,
    rating DOUBLE NOT NULL DEFAULT 1.0,  -- 1.0 for like, can extend to 1-5 scale
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, article_id),
    INDEX idx_article_ratings (article_id),
    CONSTRAINT fk_rating_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_rating_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
);

-- Populate ratings from existing likes (rating = 1.0 for likes)
INSERT IGNORE INTO user_ratings (user_id, article_id, rating, created_at)
SELECT user_id, article_id, 1.0, created_at FROM user_likes;

-- Trigger to sync likes -> ratings
DELIMITER //
CREATE TRIGGER IF NOT EXISTS sync_like_to_rating
AFTER INSERT ON user_likes
FOR EACH ROW
BEGIN
    INSERT INTO user_ratings (user_id, article_id, rating)
    VALUES (NEW.user_id, NEW.article_id, 1.0)
    ON DUPLICATE KEY UPDATE rating = 1.0;
END//
DELIMITER ;
