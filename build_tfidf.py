"""
Build TF-IDF vectors for articles and store them in MySQL for fast content-based recommendations.

Usage:
  python build_tfidf.py --csv ../data/sample_articles.csv --host localhost --user root --password secret --database news_recommender
  # Or reuse PHP config constants:
  python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv
"""

import argparse
import re
import sys

import mysql.connector
import pandas as pd
from sklearn.feature_extraction.text import TfidfVectorizer


def load_config_constants(path):
    """Parse DB constants from a PHP config file (define('DB_HOST','...'))."""
    text = open(path, "r", encoding="utf-8").read()
    def grab(key):
        m = re.search(rf"define\\(['\"]{key}['\"],\\s*['\"]([^'\"]+)['\"]\\)", text)
        return m.group(1) if m else None
    return {
        "host": grab("DB_HOST"),
        "user": grab("DB_USER"),
        "password": grab("DB_PASSWORD"),
        "database": grab("DB_NAME"),
        "port": int(grab("DB_PORT") or 3306),
    }


def upsert_articles(cursor, df):
    for _, row in df.iterrows():
        cursor.execute(
            """
            INSERT INTO articles (id, title, body, source, hero_image_url, published_at)
            VALUES (%s, %s, %s, %s, %s, %s)
            ON DUPLICATE KEY UPDATE
              title = VALUES(title),
              body = VALUES(body),
              source = VALUES(source),
              hero_image_url = VALUES(hero_image_url),
              published_at = VALUES(published_at)
            """,
            (
                int(row["id"]),
                row["title"],
                row["body"],
                row.get("source"),
                row.get("hero_image_url"),
                row.get("published_at"),
            ),
        )


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--csv", required=True, help="CSV with id,title,body,...")
    parser.add_argument("--config", help="Path to PHP config.php (optional)")
    parser.add_argument("--host", default="localhost")
    parser.add_argument("--port", type=int, default=3306)
    parser.add_argument("--user", default="root")
    parser.add_argument("--password", default="")
    parser.add_argument("--database", default="news_recommender")
    parser.add_argument("--min_df", type=int, default=2, help="Min doc freq")
    parser.add_argument("--max_features", type=int, default=50000)
    args = parser.parse_args()

    if args.config:
        cfg = load_config_constants(args.config)
        args.host = cfg["host"] or args.host
        args.user = cfg["user"] or args.user
        args.password = cfg["password"] or args.password
        args.database = cfg["database"] or args.database
        args.port = cfg["port"] or args.port

    df = pd.read_csv(args.csv)
    if "body" not in df.columns or "title" not in df.columns:
        print("CSV must contain title and body columns", file=sys.stderr)
        sys.exit(1)

    df["text"] = (df["title"].fillna("") + " " + df["body"].fillna("")).str.strip()

    vectorizer = TfidfVectorizer(
        max_features=args.max_features,
        min_df=args.min_df,
        ngram_range=(1, 2),
        stop_words="english",
    )
    tfidf = vectorizer.fit_transform(df["text"])
    terms = vectorizer.get_feature_names_out()

    conn = mysql.connector.connect(
        host=args.host,
        user=args.user,
        password=args.password,
        database=args.database,
        port=args.port,
    )
    conn.autocommit = False
    cur = conn.cursor()

    print("Upserting articles...")
    upsert_articles(cur, df)
    print("Clearing article_tfidf...")
    cur.execute("TRUNCATE TABLE article_tfidf")

    print("Inserting TF-IDF weights...")
    # Store only non-zero weights
    rows = []
    for doc_idx, article_id in enumerate(df["id"].astype(int).tolist()):
        start = tfidf.indptr[doc_idx]
        end = tfidf.indptr[doc_idx + 1]
        for idx in range(start, end):
            term = terms[tfidf.indices[idx]]
            weight = float(tfidf.data[idx])
            rows.append((term, article_id, weight))
            if len(rows) >= 5000:
                cur.executemany(
                    "INSERT INTO article_tfidf (term, article_id, weight) VALUES (%s, %s, %s)",
                    rows,
                )
                rows = []
    if rows:
        cur.executemany(
            "INSERT INTO article_tfidf (term, article_id, weight) VALUES (%s, %s, %s)",
            rows,
        )

    conn.commit()
    cur.close()
    conn.close()
    print("Done.")


if __name__ == "__main__":
    main()

