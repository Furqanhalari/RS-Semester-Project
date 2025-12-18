<?php
/**
 * Content-Based Recommendations using TF-IDF
 */

require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;

if (!$user_id) {
    json_response(['error' => 'user_id required'], 400);
}

try {
    $pdo = db();
    
    
    $stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $liked_articles = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    
    try {
        $tfidf_exists = $pdo->query("SHOW TABLES LIKE 'article_tfidf'")->rowCount() > 0;
    } catch (Exception $e) {
        $tfidf_exists = false;
    }

    
    if (empty($liked_articles) || !$tfidf_exists) {
    //cold start
        $query = "
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at,
                   COUNT(ul.user_id) as popularity
            FROM articles a
            LEFT JOIN user_likes ul ON a.id = ul.article_id
            GROUP BY a.id
            ORDER BY popularity DESC, a.published_at DESC
            LIMIT $limit
        ";
        $stmt = $pdo->prepare($query);
        $stmt->execute(); 
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($recommendations as &$rec) {
            $rec['score'] = 1.0;
        }
        
        json_response([
            'user_id' => $user_id,
            'cold_start' => true,
            'algorithm' => 'popularity_fallback',
            'count' => count($recommendations),
            'recommendations' => $recommendations
        ]);
        exit;
    }
    
    
    $tfidf_count = $pdo->query("SELECT COUNT(*) FROM article_tfidf")->fetchColumn();
    
    if ($tfidf_count == 0) {
        
        $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
        
        if (empty($placeholders)) $placeholders = '0';
        
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at
            FROM articles a
            WHERE a.id NOT IN ($placeholders)
            ORDER BY a.published_at DESC
            LIMIT $limit
        ");
        $stmt->execute($liked_articles);
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($recommendations as &$rec) {
            $rec['score'] = 0.5;
        }
        
        json_response([
            'user_id' => $user_id,
            'cold_start' => false,
            'algorithm' => 'recency_fallback_no_tfidf',
            'count' => count($recommendations),
            'recommendations' => $recommendations
        ]);
        exit;
    }
    
    
    $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
    
    if (count($liked_articles) > 50) {
        $liked_articles = array_slice($liked_articles, 0, 50);
        $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
    }

    $sql = "
        SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at,
               SUM(t1.weight * t2.weight) as score
        FROM articles a
        JOIN article_tfidf t1 ON a.id = t1.article_id
        JOIN article_tfidf t2 ON t1.term = t2.term
        WHERE t2.article_id IN ($placeholders)
          AND a.id NOT IN ($placeholders)
        GROUP BY a.id
        HAVING score > 0
        ORDER BY score DESC
        LIMIT $limit
    ";
    
    $params = array_merge($liked_articles, $liked_articles);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    
    if (!empty($recommendations)) {
        $max_score = $recommendations[0]['score'];
        if ($max_score > 0) {
            foreach ($recommendations as &$rec) {
                $rec['score'] = round($rec['score'] / $max_score, 4);
            }
        }
    }
    
    
    if (count($recommendations) < $limit) {
        $existing_ids = array_column($recommendations, 'id');
        $exclude = array_unique(array_merge($liked_articles, $existing_ids));
        
        if (!empty($exclude)) {
            $exclude_placeholders = implode(',', array_fill(0, count($exclude), '?'));
            $needed = $limit - count($recommendations);
            
            $stmt = $pdo->prepare("
                SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at
                FROM articles a
                WHERE a.id NOT IN ($exclude_placeholders)
                ORDER BY a.published_at DESC
                LIMIT $needed
            ");
            $stmt->execute($exclude);
            $popular = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($popular as &$p) {
                $p['score'] = 0.1;
            }
            
            $recommendations = array_merge($recommendations, $popular);
        }
    }
    
    json_response([
        'user_id' => $user_id,
        'cold_start' => false,
        'algorithm' => 'content_based_tfidf',
        'count' => count($recommendations),
        'recommendations' => $recommendations
    ]);
    
} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}
