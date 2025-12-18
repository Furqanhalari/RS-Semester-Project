<?php
require_once __DIR__ . '/web/db.php';

$pdo = db();

echo "--- Calculation Start ---\n";

// 1. Calculate Item-Item Similarity (Cosine)
echo "Calculating Item-Item Similarities...\n";
$pdo->exec("TRUNCATE TABLE item_similarity");

// Get all articles with likes
$stmt = $pdo->query("SELECT DISTINCT article_id FROM user_likes");
$articles = $stmt->fetchAll(PDO::FETCH_COLUMN);
$n = count($articles);
echo "Found $n liked articles.\n";

$count = 0;
for ($i = 0; $i < $n; $i++) {
    for ($j = $i + 1; $j < $n; $j++) {
        $a1 = $articles[$i];
        $a2 = $articles[$j];
        
        // Get users who liked a1
        $stmt = $pdo->prepare("SELECT user_id FROM user_likes WHERE article_id = ?");
        $stmt->execute([$a1]);
        $u1 = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Get users who liked a2
        $stmt->execute([$a2]);
        $u2 = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Cosine Sim
        $intersection = count(array_intersect($u1, $u2));
        $denom = sqrt(count($u1) * count($u2));
        
        if ($denom > 0) {
            $sim = $intersection / $denom;
            if ($sim > 0.1) {
                // Insert both directions
                $ins = $pdo->prepare("INSERT INTO item_similarity (article_a, article_b, similarity, method) VALUES (?, ?, ?, 'cosine')");
                $ins->execute([$a1, $a2, $sim]);
                $ins->execute([$a2, $a1, $sim]);
                $count++;
            }
        }
    }
}
echo "Inserted $count item similarities.\n";

// 2. Calculate User-User Similarity (Cosine)
echo "Calculating User-User Similarities...\n";
$pdo->exec("TRUNCATE TABLE user_similarity");

// Get all users with likes
$stmt = $pdo->query("SELECT DISTINCT user_id FROM user_likes");
$users = $stmt->fetchAll(PDO::FETCH_COLUMN);
$n_users = count($users);
echo "Found $n_users users with likes.\n";

$u_count = 0;
for ($i = 0; $i < $n_users; $i++) {
    for ($j = $i + 1; $j < $n_users; $j++) {
        $u1 = $users[$i];
        $u2 = $users[$j];
        
        // Get articles liked by u1
        $stmt = $pdo->prepare("SELECT article_id FROM user_likes WHERE user_id = ?");
        $stmt->execute([$u1]);
        $likes1 = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Get articles liked by u2
        $stmt->execute([$u2]);
        $likes2 = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Cosine Sim
        $intersection = count(array_intersect($likes1, $likes2));
        $denom = sqrt(count($likes1) * count($likes2));
        
        if ($denom > 0) {
            $sim = $intersection / $denom;
            if ($sim > 0.1) {
                // Insert both directions
                $ins = $pdo->prepare("INSERT INTO user_similarity (user_a, user_b, similarity, method) VALUES (?, ?, ?, 'cosine')");
                $ins->execute([$u1, $u2, $sim]);
                $ins->execute([$u2, $u1, $sim]);
                $u_count++;
            }
        }
    }
}
echo "Inserted $u_count user similarities.\n";
echo "--- Calculation Done ---\n";
