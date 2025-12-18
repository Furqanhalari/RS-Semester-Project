<?php
/**
 * Item-Item Collaborative Filtering Recommender
 */

require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
$similarity = $_GET['similarity'] ?? 'cosine';

if (!$user_id) {
    json_response(['error' => 'user_id required'], 400);
}

try {
    $pdo = db();
    
    
    $stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $liked_articles = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($liked_articles)) {
        
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at,
                   COUNT(ul.user_id) as popularity
            FROM articles a
            LEFT JOIN user_likes ul ON a.id = ul.article_id
            GROUP BY a.id
            ORDER BY popularity DESC, a.published_at DESC
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        json_response([
            'recommendations' => $recommendations,
            'liked_articles_count' => 0,
            'method' => 'popularity_fallback'
        ]);
        exit; 
    }
    
    
    if (count($liked_articles) > 50) $liked_articles = array_slice($liked_articles, 0, 50);
    $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
    
    
    $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
    
    
    
    
    
    
    
    
    $stmt = $pdo->prepare("
        SELECT article_a, article_b, similarity
        FROM item_similarity
        WHERE article_a IN ($placeholders)
          AND method = ?
          AND similarity > 0
    ");
    
    
    $params = $liked_articles;
    $params[] = $similarity;
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($rows)) {
        
        $stmt = $pdo->prepare("
            SELECT article_b as article_a, article_a as article_b, similarity
            FROM item_similarity
            WHERE article_b IN ($placeholders)
              AND method = ?
              AND similarity > 0
        ");
        $stmt->execute($params);
        $rows = array_merge($rows, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
    
    
    $scores = [];
    foreach ($rows as $r) {
        $candidate_id = $r['article_b'];
        
        if (in_array($candidate_id, $liked_articles)) continue;
        
        if (!isset($scores[$candidate_id])) $scores[$candidate_id] = 0;
        $scores[$candidate_id] += $r['similarity'];
    }
    
    
    arsort($scores);
    
    
    $top_ids = array_slice(array_keys($scores), 0, $limit);
    
    if (!empty($top_ids)) {
        $id_placeholders = implode(',', array_fill(0, count($top_ids), '?'));
        
        
        $stmt = $pdo->prepare("
            SELECT id, title, body, source, hero_image_url, published_at
            FROM articles
            WHERE id IN ($id_placeholders)
        ");
        $stmt->execute($top_ids);
        $articles_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        
        $article_map = [];
        foreach ($articles_data as $a) $article_map[$a['id']] = $a;
        
        $recommendations = [];
        foreach ($top_ids as $id) {
            if (isset($article_map[$id])) {
                $rec = $article_map[$id];
                $rec['score'] = $scores[$id];
                $recommendations[] = $rec;
            }
        }
    }
    
    
    if (!empty($recommendations)) {
        $max_score = $recommendations[0]['score'];
        if ($max_score > 0) {
            foreach ($recommendations as &$rec) {
                $rec['score'] = round($rec['score'] / $max_score, 4);
            }
        }
    }
    
    
    if (empty($recommendations)) {
        
        $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
        
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at
            FROM articles a
            WHERE a.id NOT IN ($placeholders)
            ORDER BY a.published_at DESC
            LIMIT $limit
        ");
        $stmt->execute($liked_articles);
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    json_response([
        'recommendations' => $recommendations,
        'liked_articles_count' => count($liked_articles),
        'method' => 'item_item_cf_' . $similarity
    ]);
    
} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}