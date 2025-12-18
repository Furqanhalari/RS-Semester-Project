"""
Precompute User-User and Item-Item similarity matrices.

Usage:
  python build_similarities.py --config ../web/config.php
  python build_similarities.py --host localhost --user root --password secret --database news_recommender
"""

import argparse
import re
import sys
from collections import defaultdict
import numpy as np
from scipy.sparse import csr_matrix
from sklearn.metrics.pairwise import cosine_similarity
import mysql.connector


def load_config_constants(path):
    """Parse DB constants from a PHP config file."""
    text = open(path, "r", encoding="utf-8").read()
    def grab(key):
        m = re.search(rf"define\(['\"]({key})['\"],\s*['\"]([^'\"]+)['\"]\)", text)
        return m.group(2) if m else None
    return {
        "host": grab("DB_HOST"),
        "user": grab("DB_USER"),
        "password": grab("DB_PASSWORD"),
        "database": grab("DB_NAME"),
        "port": int(grab("DB_PORT") or 3306),
    }


def get_user_item_matrix(cursor):
    """Build user-item rating matrix from database."""
    cursor.execute("SELECT user_id, article_id, rating FROM user_ratings")
    rows = cursor.fetchall()
    
    if not rows:
        return None, [], []
    
    # Create mappings
    users = sorted(set(r[0] for r in rows))
    items = sorted(set(r[1] for r in rows))
    user_idx = {u: i for i, u in enumerate(users)}
    item_idx = {a: i for i, a in enumerate(items)}
    
    # Build sparse matrix
    data, row_ind, col_ind = [], [], []
    for user_id, article_id, rating in rows:
        data.append(rating)
        row_ind.append(user_idx[user_id])
        col_ind.append(item_idx[article_id])
    
    matrix = csr_matrix((data, (row_ind, col_ind)), shape=(len(users), len(items)))
    return matrix, users, items


def compute_user_similarities(matrix, users, top_k=50):
    """Compute user-user cosine similarities."""
    print(f"Computing user-user similarities for {len(users)} users...")
    
    # Cosine similarity between user vectors
    sim_matrix = cosine_similarity(matrix)
    
    results = []
    for i, user_a in enumerate(users):
        # Get top-k similar users (excluding self)
        sims = list(enumerate(sim_matrix[i]))
        sims = [(j, s) for j, s in sims if j != i and s > 0]
        sims.sort(key=lambda x: -x[1])
        
        for j, similarity in sims[:top_k]:
            user_b = users[j]
            results.append((user_a, user_b, float(similarity), 'cosine'))
    
    return results


def compute_item_similarities(matrix, items, top_k=50):
    """Compute item-item cosine similarities."""
    print(f"Computing item-item similarities for {len(items)} items...")
    
    # Transpose matrix: items as rows, users as columns
    item_matrix = matrix.T
    
    # Cosine similarity between item vectors
    sim_matrix = cosine_similarity(item_matrix)
    
    results = []
    for i, item_a in enumerate(items):
        sims = list(enumerate(sim_matrix[i]))
        sims = [(j, s) for j, s in sims if j != i and s > 0]
        sims.sort(key=lambda x: -x[1])
        
        for j, similarity in sims[:top_k]:
            item_b = items[j]
            results.append((item_a, item_b, float(similarity), 'cosine'))
    
    return results


def compute_jaccard_item_similarities(cursor, items, top_k=50):
    """Compute item-item Jaccard similarities based on co-occurrence."""
    print(f"Computing Jaccard item similarities for {len(items)} items...")
    
    # Get users per item
    item_users = defaultdict(set)
    cursor.execute("SELECT article_id, user_id FROM user_ratings")
    for article_id, user_id in cursor.fetchall():
        item_users[article_id].add(user_id)
    
    results = []
    items_list = list(items)
    
    for i, item_a in enumerate(items_list):
        if i % 100 == 0:
            print(f"  Processing item {i}/{len(items_list)}")
        
        users_a = item_users.get(item_a, set())
        if not users_a:
            continue
        
        sims = []
        for j, item_b in enumerate(items_list):
            if i == j:
                continue
            
            users_b = item_users.get(item_b, set())
            if not users_b:
                continue
            
            intersection = len(users_a & users_b)
            union = len(users_a | users_b)
            
            if union > 0 and intersection > 0:
                jaccard = intersection / union
                sims.append((item_b, jaccard))
        
        sims.sort(key=lambda x: -x[1])
        for item_b, similarity in sims[:top_k]:
            results.append((item_a, item_b, similarity, 'jaccard'))
    
    return results


def store_user_similarities(cursor, similarities):
    """Store user similarities in database."""
    print(f"Storing {len(similarities)} user similarities...")
    cursor.execute("DELETE FROM user_similarity")
    
    batch = []
    for user_a, user_b, sim, method in similarities:
        batch.append((user_a, user_b, sim, method))
        if len(batch) >= 5000:
            cursor.executemany(
                "INSERT INTO user_similarity (user_a, user_b, similarity, method) VALUES (%s, %s, %s, %s)",
                batch
            )
            batch = []
    
    if batch:
        cursor.executemany(
            "INSERT INTO user_similarity (user_a, user_b, similarity, method) VALUES (%s, %s, %s, %s)",
            batch
        )


def store_item_similarities(cursor, similarities):
    """Store item similarities in database."""
    print(f"Storing {len(similarities)} item similarities...")
    cursor.execute("DELETE FROM item_similarity")
    
    batch = []
    for item_a, item_b, sim, method in similarities:
        batch.append((item_a, item_b, sim, method))
        if len(batch) >= 5000:
            cursor.executemany(
                "INSERT INTO item_similarity (article_a, article_b, similarity, method) VALUES (%s, %s, %s, %s)",
                batch
            )
            batch = []
    
    if batch:
        cursor.executemany(
            "INSERT INTO item_similarity (article_a, article_b, similarity, method) VALUES (%s, %s, %s, %s)",
            batch
        )


def main():
    parser = argparse.ArgumentParser(description="Build similarity matrices for CF")
    parser.add_argument("--config", help="Path to PHP config.php")
    parser.add_argument("--host", default="localhost")
    parser.add_argument("--port", type=int, default=3306)
    parser.add_argument("--user", default="root")
    parser.add_argument("--password", default="")
    parser.add_argument("--database", default="news_recommender")
    parser.add_argument("--top_k", type=int, default=50, help="Top-K similar items/users to store")
    parser.add_argument("--skip_user", action="store_true", help="Skip user-user similarity")
    parser.add_argument("--skip_item", action="store_true", help="Skip item-item similarity")
    parser.add_argument("--include_jaccard", action="store_true", help="Also compute Jaccard for items")
    args = parser.parse_args()
    
    if args.config:
        cfg = load_config_constants(args.config)
        args.host = cfg["host"] or args.host
        args.user = cfg["user"] or args.user
        args.password = cfg["password"] or args.password
        args.database = cfg["database"] or args.database
        args.port = cfg["port"] or args.port
    
    conn = mysql.connector.connect(
        host=args.host,
        user=args.user,
        password=args.password,
        database=args.database,
        port=args.port,
    )
    conn.autocommit = False
    cursor = conn.cursor()
    
    # Get user-item matrix
    matrix, users, items = get_user_item_matrix(cursor)
    
    if matrix is None:
        print("No ratings found in database. Add some user interactions first.")
        sys.exit(1)
    
    print(f"Matrix shape: {matrix.shape} ({len(users)} users, {len(items)} items)")
    print(f"Sparsity: {1 - matrix.nnz / (matrix.shape[0] * matrix.shape[1]):.2%}")
    
    # Compute and store user-user similarities
    if not args.skip_user:
        user_sims = compute_user_similarities(matrix, users, args.top_k)
        store_user_similarities(cursor, user_sims)
    
    # Compute and store item-item similarities (cosine)
    if not args.skip_item:
        item_sims = compute_item_similarities(matrix, items, args.top_k)
        
        # Optionally add Jaccard similarities
        if args.include_jaccard:
            jaccard_sims = compute_jaccard_item_similarities(cursor, items, args.top_k)
            item_sims.extend(jaccard_sims)
        
        store_item_similarities(cursor, item_sims)
    
    conn.commit()
    cursor.close()
    conn.close()
    print("Done!")


if __name__ == "__main__":
    main()
