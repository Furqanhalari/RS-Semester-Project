<?php
require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$pdo = db();

if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'user_likes' && isset($_GET['user_id'])) {
        $stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
        $stmt->execute([intval($_GET['user_id'])]);
        json_response(['likes' => array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN))]);
    }

    if ($action === 'stats' && isset($_GET['user_id'])) {
        $user_id = intval($_GET['user_id']);
        
        $total = $pdo->query("SELECT COUNT(*) FROM articles")->fetchColumn();
        
        $likes = $pdo->prepare("SELECT COUNT(*) FROM user_likes WHERE user_id = ?");
        $likes->execute([$user_id]);
        
        $views = $pdo->prepare("SELECT COUNT(*) FROM user_views WHERE user_id = ?");
        $views->execute([$user_id]);
        
        json_response([
            'total_articles' => intval($total),
            'user_likes' => intval($likes->fetchColumn()),
            'user_views' => intval($views->fetchColumn())
        ]);
    }

    if ($action === 'list') {
        $limit = min(intval($_GET['limit'] ?? 30), 100);
        $stmt = $pdo->prepare('SELECT id, title, body, source, hero_image_url, published_at FROM articles ORDER BY published_at DESC LIMIT ?');
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        json_response(['articles' => $stmt->fetchAll()]);
    }
}


if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $action = $input['action'] ?? '';
    
    if ($action === 'like') {
        $user_id = intval($input['user_id'] ?? 0);
        $article_id = intval($input['article_id'] ?? 0);
        
        if (!$user_id || !$article_id) {
            json_response(['message' => 'user_id and article_id required'], 400);
        }
        
        try {

            $stmt = $pdo->prepare('INSERT IGNORE INTO user_likes (user_id, article_id) VALUES (?, ?)');
            $stmt->execute([$user_id, $article_id]);
            
            $stmt = $pdo->prepare('INSERT INTO user_ratings (user_id, article_id, rating) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE rating = 1');
            $stmt->execute([$user_id, $article_id]);
            
            json_response(['success' => true, 'message' => 'Article liked']);
        } catch (Exception $e) {
            json_response(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    if ($action === 'unlike') {
        $user_id = intval($input['user_id'] ?? 0);
        $article_id = intval($input['article_id'] ?? 0);
        
        if (!$user_id || !$article_id) {
            json_response(['message' => 'user_id and article_id required'], 400);
        }
        
        try {
            $stmt = $pdo->prepare('DELETE FROM user_likes WHERE user_id = ? AND article_id = ?');
            $stmt->execute([$user_id, $article_id]);
            
            $stmt = $pdo->prepare('DELETE FROM user_ratings WHERE user_id = ? AND article_id = ?');
            $stmt->execute([$user_id, $article_id]);
            
            json_response(['success' => true, 'message' => 'Article unliked']);
        } catch (Exception $e) {
            json_response(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    if ($action === 'view') {
        $user_id = intval($input['user_id'] ?? 0);
        $article_id = intval($input['article_id'] ?? 0);
        
        if ($user_id && $article_id) {
            try {
                $stmt = $pdo->prepare('INSERT INTO user_views (user_id, article_id) VALUES (?, ?)');
                $stmt->execute([$user_id, $article_id]);
                json_response(['success' => true]);
            } catch (Exception $e) {
                json_response(['success' => false], 200); 
            }
        } else {
             json_response(['message' => 'Missing params'], 400);
        }
    }
}

http_response_code(405);
json_response(['message' => 'Method not allowed'], 405);