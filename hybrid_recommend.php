<?php
/**
 * Hybrid Recommender - Combines CB + User-CF + Item-CF
 * 
 * Parameters:
 *   - user_id: Target user
 *   - limit: Number of recommendations (default 10)
 *   - w_cb: Weight for Content-Based (default 0.33)
 *   - w_user_cf: Weight for User-User CF (default 0.33)
 *   - w_item_cf: Weight for Item-Item CF (default 0.34)
 */

header('Content-Type: application/json');
require_once 'db.php';

$user_id = intval($_GET['user_id'] ?? 0);
$limit = intval($_GET['limit'] ?? 10);
$w_cb = floatval($_GET['w_cb'] ?? 0.33);
$w_user_cf = floatval($_GET['w_user_cf'] ?? 0.33);
$w_item_cf = floatval($_GET['w_item_cf'] ?? 0.34);


$total_weight = $w_cb + $w_user_cf + $w_item_cf;
if ($total_weight > 0) {
    $w_cb /= $total_weight;
    $w_user_cf /= $total_weight;
    $w_item_cf /= $total_weight;
}

if (!$user_id) {
    echo json_encode(['error' => 'user_id required']);
    exit;
}

try {
    $pdo = db();
    
    
    $liked_stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
    $liked_stmt->execute([$user_id]);
    $liked_ids = $liked_stmt->fetchAll(PDO::FETCH_COLUMN);
    $liked_set = array_flip($liked_ids);
    
    
    $articles_stmt = $pdo->query("SELECT id, title, body, source, hero_image_url, published_at FROM articles ORDER BY published_at DESC LIMIT 200");
    $all_articles = $articles_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    
    $scores = [];
    foreach ($all_articles as $article) {
        $scores[$article['id']] = [
            'cb' => 0,
            'user_cf' => 0,
            'item_cf' => 0,
            'article' => $article
        ];
    }
    
    
    if ($w_cb > 0 && !empty($liked_ids)) {
        
        $placeholders = implode(',', array_fill(0, count($liked_ids), '?'));
        $terms_stmt = $pdo->prepare("
            SELECT term, AVG(weight) as avg_weight 
            FROM article_tfidf 
            WHERE article_id IN ($placeholders) 
            GROUP BY term 
            ORDER BY avg_weight DESC 
            LIMIT 100
        ");
        $terms_stmt->execute($liked_ids);
        $user_terms = $terms_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        if (!empty($user_terms)) {
            
            $term_list = array_keys($user_terms);
            $term_placeholders = implode(',', array_fill(0, count($term_list), '?'));
            
            $cb_stmt = $pdo->prepare("
                SELECT article_id, SUM(weight) as score
                FROM article_tfidf
                WHERE term IN ($term_placeholders)
                GROUP BY article_id
            ");
            $cb_stmt->execute($term_list);
            $cb_scores = $cb_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            
            $max_cb = max($cb_scores) ?: 1;
            foreach ($cb_scores as $aid => $score) {
                if (isset($scores[$aid])) {
                    $scores[$aid]['cb'] = $score / $max_cb;
                }
            }
        }
    }
    
    
    if ($w_user_cf > 0) {
        
        $sim_stmt = $pdo->prepare("
            SELECT user_b as similar_user, similarity
            FROM user_similarity
            WHERE user_a = ? AND similarity > 0
            ORDER BY similarity DESC
            LIMIT 50
        ");
        $sim_stmt->execute([$user_id]);
        $similar_users = $sim_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        
        if (empty($similar_users)) {
             $sim_stmt = $pdo->prepare("
                SELECT user_a as similar_user, similarity
                FROM user_similarity
                WHERE user_b = ? AND similarity > 0
                ORDER BY similarity DESC
                LIMIT 50
            ");
            $sim_stmt->execute([$user_id]);
            $similar_users = $sim_stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        if (!empty($similar_users)) {
            
            foreach ($similar_users as $su) {
                $su_likes_stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
                $su_likes_stmt->execute([$su['similar_user']]);
                $su_likes = $su_likes_stmt->fetchAll(PDO::FETCH_COLUMN);
                
                foreach ($su_likes as $aid) {
                    if (isset($scores[$aid])) {
                        $scores[$aid]['user_cf'] += $su['similarity'];
                    }
                }
            }
            
            
            $max_ucf = 0;
            foreach ($scores as $aid => $s) {
                if ($s['user_cf'] > $max_ucf) $max_ucf = $s['user_cf'];
            }
            if ($max_ucf > 0) {
                foreach ($scores as $aid => &$s) {
                    $s['user_cf'] /= $max_ucf;
                }
            }
        }
    }
    
    
    if ($w_item_cf > 0 && !empty($liked_ids)) {
        
        $placeholders = implode(',', array_fill(0, count($liked_ids), '?'));
        
        $item_sim_stmt = $pdo->prepare("
            SELECT article_b as similar_article, similarity
            FROM item_similarity
            WHERE article_a IN ($placeholders) 
              AND similarity > 0
              AND method = 'cosine' 
        ");
        $item_sim_stmt->execute($liked_ids);
        $sim_rows = $item_sim_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($sim_rows)) {
            
             $item_sim_stmt = $pdo->prepare("
                SELECT article_a as similar_article, similarity
                FROM item_similarity
                WHERE article_b IN ($placeholders) 
                  AND similarity > 0
                  AND method = 'cosine' 
            ");
            $item_sim_stmt->execute($liked_ids);
            $sim_rows = array_merge($sim_rows, $item_sim_stmt->fetchAll(PDO::FETCH_ASSOC));
        }

        
        $item_scores = [];
        foreach ($sim_rows as $row) {
            $aid = $row['similar_article'];
            if (!isset($item_scores[$aid])) $item_scores[$aid] = 0;
            $item_scores[$aid] += $row['similarity'];
        }

        
        $max_icf = 0;
        foreach ($item_scores as $aid => $s) {
            if ($s > $max_icf) $max_icf = $s;
        }
        
        if ($max_icf > 0) {
            foreach ($item_scores as $aid => $val) {
                if (isset($scores[$aid])) {
                    $scores[$aid]['item_cf'] = $val / $max_icf;
                }
            }
        }
    }
    
    
    $final_scores = [];
    foreach ($scores as $aid => $s) {
        
        if (isset($liked_set[$aid])) continue;
        
        $final = ($w_cb * $s['cb']) + ($w_user_cf * $s['user_cf']) + ($w_item_cf * $s['item_cf']);
        
        if ($final > 0) {
            $final_scores[$aid] = [
                'score' => $final,
                'cb_score' => $s['cb'],
                'user_cf_score' => $s['user_cf'],
                'item_cf_score' => $s['item_cf'],
                'article' => $s['article']
            ];
        }
    }
    
    
    uasort($final_scores, fn($a, $b) => $b['score'] <=> $a['score']);
    
    
    $recommendations = [];
    $count = 0;
    foreach ($final_scores as $aid => $data) {
        if ($count >= $limit) break;
        
        $rec = $data['article'];
        $rec['id'] = intval($aid);
        $rec['score'] = round($data['score'], 4);
        $rec['scores'] = [
            'content_based' => round($data['cb_score'], 4),
            'user_cf' => round($data['user_cf_score'], 4),
            'item_cf' => round($data['item_cf_score'], 4)
        ];
        $recommendations[] = $rec;
        $count++;
    }
    
    
    if (empty($recommendations)) {
        $popular_stmt = $pdo->prepare("
            SELECT a.id, a.title, a.body, a.source, a.hero_image_url, a.published_at,
                   COUNT(ul.id) as like_count
            FROM articles a
            LEFT JOIN user_likes ul ON a.id = ul.article_id
            WHERE a.id NOT IN (SELECT article_id FROM user_likes WHERE user_id = ?)
            GROUP BY a.id
            ORDER BY like_count DESC, a.published_at DESC
            LIMIT $limit
        ");
        $popular_stmt->execute([$user_id]);
        $recommendations = $popular_stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($recommendations as &$rec) {
            $rec['id'] = intval($rec['id']);
            $rec['score'] = 0;
            $rec['fallback'] = 'popular';
        }
    }
    
    echo json_encode([
        'success' => true,
        'user_id' => $user_id,
        'weights' => [
            'content_based' => round($w_cb, 2),
            'user_cf' => round($w_user_cf, 2),
            'item_cf' => round($w_item_cf, 2)
        ],
        'recommendations' => $recommendations
    ]);
    
} catch (PDOException $e) {
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
