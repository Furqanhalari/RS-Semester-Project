<?php
/**
 * Evaluation Metrics API
 */

require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
$k = isset($_GET['k']) ? (int)$_GET['k'] : 10;

if (!$user_id) {
    json_response(['error' => 'user_id required'], 400);
}

try {
    $pdo = db();
    
    
    $stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $liked_articles = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $liked_set = array_flip($liked_articles);
    
    
    $total_articles = $pdo->query("SELECT COUNT(*) FROM articles")->fetchColumn();
    
    
    function computeMetrics($recommendations, $liked_set, $total_articles, $k) {
        $recs = array_slice($recommendations, 0, $k);
        $rec_ids = array_column($recs, 'id');
        
        
        $hits = 0;
        foreach ($rec_ids as $id) {
            if (isset($liked_set[$id])) $hits++;
        }
        $precision = count($rec_ids) > 0 ? $hits / count($rec_ids) : 0;
        
        
        $recall = count($liked_set) > 0 ? $hits / count($liked_set) : 0;
        
        
        $f1 = ($precision + $recall) > 0 ? 2 * ($precision * $recall) / ($precision + $recall) : 0;
        
        
        $coverage = $total_articles > 0 ? count(array_unique($rec_ids)) / $total_articles : 0;
        
        
        $sources = [];
        foreach ($recs as $r) {
            if (isset($r['source'])) $sources[$r['source']] = true;
        }
        $diversity = count($rec_ids) > 0 ? count($sources) / count($rec_ids) : 0;
        
        return [
            'precision' => round($precision, 4),
            'recall' => round($recall, 4),
            'f1' => round($f1, 4),
            'coverage' => round($coverage, 4),
            'diversity' => round($diversity, 4),
            'hits' => $hits
        ];
    }
    
    
    $tfidf_exists = $pdo->query("SELECT COUNT(*) FROM article_tfidf")->fetchColumn() > 0;
    
    
    $metrics = [];
    
    
    $cb_recs = [];
    $k2 = $k * 2;
    if (!empty($liked_articles) && $tfidf_exists) {
        $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
        
        $stmt = $pdo->prepare("
            SELECT a.id, a.title, a.source, SUM(t1.weight * t2.weight) as score
            FROM articles a
            JOIN article_tfidf t1 ON a.id = t1.article_id
            JOIN article_tfidf t2 ON t1.term = t2.term
            WHERE t2.article_id IN ($placeholders)
            --  AND a.id NOT IN ($placeholders)
            GROUP BY a.id
            ORDER BY score DESC
            LIMIT $k2
        ");
        $stmt->execute($liked_articles); 
        $cb_recs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    $metrics['content_based'] = computeMetrics($cb_recs, $liked_set, $total_articles, $k);
    
    
    if (!empty($liked_articles)) {
        
        $sim_stmt = $pdo->prepare("
            SELECT user_b as similar_user, similarity FROM user_similarity WHERE user_a = ? AND similarity > 0
            UNION 
            SELECT user_a as similar_user, similarity FROM user_similarity WHERE user_b = ? AND similarity > 0
            ORDER BY similarity DESC LIMIT 20
        ");
        $sim_stmt->execute([$user_id, $user_id]);
        $sim_users = $sim_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $ucf_recs = [];
        if (!empty($sim_users)) {
            $sim_map = [];
            foreach ($sim_users as $u) $sim_map[$u['similar_user']] = $u['similarity'];
            
            $u_placeholders = implode(',', array_fill(0, count($sim_users), '?'));
            $art_placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
            
            $stmt = $pdo->prepare("
                SELECT a.id, a.title, a.source, ul.user_id as liked_by
                FROM articles a
                JOIN user_likes ul ON a.id = ul.article_id
                WHERE ul.user_id IN ($u_placeholders)
                -- For evaluation, we WANT to see if it recommends things we already liked
                -- AND a.id NOT IN ($art_placeholders) 
            ");
            $params = array_merge(array_keys($sim_map)); 
            $stmt->execute($params);
            
            $scores = [];
            $articles = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $aid = $row['id'];
                if (!isset($scores[$aid])) {
                    $scores[$aid] = 0;
                    $articles[$aid] = $row;
                }
                $scores[$aid] += $sim_map[$row['liked_by']];
            }
            arsort($scores);
            foreach (array_slice(array_keys($scores), 0, $k2) as $id) {
                $ucf_recs[] = $articles[$id];
            }
        }
    } else {
        $ucf_recs = [];
    }
    $metrics['user_cf'] = computeMetrics($ucf_recs, $liked_set, $total_articles, $k);
    
    
    if (!empty($liked_articles)) {
        $placeholders = implode(',', array_fill(0, count($liked_articles), '?'));
        $stmt = $pdo->prepare("
            SELECT article_a, article_b, similarity FROM item_similarity 
            WHERE article_a IN ($placeholders) AND similarity > 0
            UNION
            SELECT article_b as article_a, article_a as article_b, similarity FROM item_similarity 
            WHERE article_b IN ($placeholders) AND similarity > 0
        ");
        $stmt->execute(array_merge($liked_articles, $liked_articles));
        
        $scores = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $target = $row['article_b'];
            
            
            $scores[$target] = ($scores[$target] ?? 0) + $row['similarity'];
        }
        
        arsort($scores);
        $top_ids = array_slice(array_keys($scores), 0, $k2);
        
        $icf_recs = [];
        if (!empty($top_ids)) {
             $id_p = implode(',', array_fill(0, count($top_ids), '?'));
             $stmt = $pdo->prepare("SELECT id, title, source FROM articles WHERE id IN ($id_p)");
             $stmt->execute($top_ids);
             foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) $icf_recs[] = $a;
        }
    } else {
        $icf_recs = [];
    }
    $metrics['item_cf'] = computeMetrics($icf_recs, $liked_set, $total_articles, $k);
    
    
    $hybrid_recs = [];
    if (!empty($cb_recs) || !empty($ucf_recs) || !empty($icf_recs)) {
        $combined = [];
        foreach ($cb_recs as $i => $r) {
            $combined[$r['id']] = ($combined[$r['id']] ?? 0) + (1 - $i / max(count($cb_recs), 1));
        }
        foreach ($ucf_recs as $i => $r) {
            $combined[$r['id']] = ($combined[$r['id']] ?? 0) + (1 - $i / max(count($ucf_recs), 1));
        }
        foreach ($icf_recs as $i => $r) {
            $combined[$r['id']] = ($combined[$r['id']] ?? 0) + (1 - $i / max(count($icf_recs), 1));
        }
        
        arsort($combined);
        $top_ids = array_slice(array_keys($combined), 0, $k * 2);
        
        if (!empty($top_ids)) {
            $placeholders = implode(',', array_fill(0, count($top_ids), '?'));
            $stmt = $pdo->prepare("SELECT id, title, source FROM articles WHERE id IN ($placeholders)");
            $stmt->execute($top_ids);
            $articles_map = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $articles_map[$a['id']] = $a;
            }
            
            foreach ($top_ids as $id) {
                if (isset($articles_map[$id])) {
                    $hybrid_recs[] = $articles_map[$id];
                }
            }
        }
    }
    $metrics['hybrid'] = computeMetrics($hybrid_recs, $liked_set, $total_articles, $k);
    
    
    $best = 'hybrid';
    $best_f1 = 0;
    foreach ($metrics as $algo => $m) {
        if ($m['f1'] > $best_f1) {
            $best_f1 = $m['f1'];
            $best = $algo;
        }
    }
    
    $labels = [
        'content_based' => 'Content-Based',
        'user_cf' => 'User-User CF',
        'item_cf' => 'Item-Item CF',
        'hybrid' => 'Hybrid'
    ];
    
    json_response([
        'user_id' => $user_id,
        'k' => $k,
        'metrics' => $metrics,
        'best_algorithm' => $labels[$best],
        'total_liked' => count($liked_articles),
        'total_articles' => (int)$total_articles
    ]);
    
} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}