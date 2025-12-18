<?php
/**
 * User-User Collaborative Filtering Recommender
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
    $user_likes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($user_likes)) {
        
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
            'similar_users_count' => 0,
            'method' => 'popularity_fallback'
        ]);
        exit; 
    }
    
    
    if (count($user_likes) > 50) $user_likes = array_slice($user_likes, 0, 50);

    
    $stmt = $pdo->prepare("
        SELECT user_b as similar_user, similarity
        FROM user_similarity
        WHERE user_a = ? 
          AND method = ?
          AND similarity > 0
        ORDER BY similarity DESC
        LIMIT 20
    ");
    $stmt->execute([$user_id, $similarity]);
    $similar_users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($similar_users)) {
       
        $stmt = $pdo->prepare("
            SELECT user_a as similar_user, similarity
            FROM user_similarity
            WHERE user_b = ? 
              AND method = ?
              AND similarity > 0
            ORDER BY similarity DESC
            LIMIT 20
        ");
        $stmt->execute([$user_id, $similarity]);
        $similar_users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    if (empty($similar_users)) {
        
        
        $placeholders = implode(',', array_fill(0, count($user_likes), '?'));
        
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at
            FROM articles a
            WHERE a.id NOT IN ($placeholders)
            ORDER BY a.published_at DESC
            LIMIT $limit
        ");
        $stmt->execute($user_likes);
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        json_response([
            'recommendations' => $recommendations,
            'similar_users_count' => 0,
            'method' => 'no_similar_users_fallback'
        ]);
        exit; 
    }
  
    $sim_map = [];
    foreach ($similar_users as $row) {
        $sim_map[$row['similar_user']] = $row['similarity'];
    }
    
    $similar_user_ids = array_keys($sim_map);
    $user_placeholders = implode(',', array_fill(0, count($similar_user_ids), '?'));
    $liked_placeholders = implode(',', array_fill(0, count($user_likes), '?'));
    
    
    $stmt = $pdo->prepare("
        SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at,
               ul.user_id as liked_by_user
        FROM articles a
        JOIN user_likes ul ON a.id = ul.article_id
        WHERE ul.user_id IN ($user_placeholders)
          AND a.id NOT IN ($liked_placeholders)
    ");
    
    $params = array_merge($similar_user_ids, $user_likes);
    $stmt->execute($params);
    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    
    $scores = [];
    $articles = [];
    
    foreach ($candidates as $row) {
        $aid = $row['id'];
        $uid = $row['liked_by_user'];
        
        if (!isset($scores[$aid])) {
            $scores[$aid] = 0;
            $articles[$aid] = $row;
            unset($articles[$aid]['liked_by_user']); 
        }
        
        
        $scores[$aid] += $sim_map[$uid];
    }
    
    
    arsort($scores);
    
    $recommendations = [];
    $count = 0;
    foreach ($scores as $aid => $score) {
        if ($count >= $limit) break;
        $idx = count($recommendations);
        $recommendations[$idx] = $articles[$aid];
        $recommendations[$idx]['score'] = $score; 
        $count++;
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
        $placeholders = implode(',', array_fill(0, count($user_likes), '?'));
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at
            FROM articles a
            WHERE a.id NOT IN ($placeholders)
            ORDER BY a.published_at DESC
            LIMIT $limit
        ");
        $stmt->execute($user_likes);
        $recommendations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    json_response([
        'recommendations' => $recommendations,
        'similar_users_count' => count($similar_users),
        'method' => 'user_user_cf_' . $similarity
    ]);
    
} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}