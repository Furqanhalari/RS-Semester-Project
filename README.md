# News Recommender System

A full-stack personalized news recommendation application built with **PHP 8**, **MySQL**, and **JavaScript**. It implements multiple recommendation algorithms (Content-Based, Collaborative Filtering, Hybrid) to provide tailored news feeds to users.

## 🚀 Key Features
- **Personalized Dashboard**: Users see article recommendations based on their interaction history.
- **Multiple Algorithms**: Switch between Content-Based, User-User CF, Item-Item CF, and Hybrid models.
- **Real-time Interactions**: Like/Unlike articles to instantly update your preferences.
- **Cold Start Handling**: Smart fallback to "Popular" or "Recent" articles for new users.
- **Responsive UI**: Modern, dark-themed interface built with vanilla CSS.
- **Evaluation Metrics**: Built-in tab to visualize simple performance metrics (Precision, Coverage, etc.).

---

## 🧠 Algorithms & Implementation

### 1. Content-Based Filtering
**File:** `web/recommend.php` (Logic)
- **Concept:** Recommends articles similar to what you have liked in the past based on text content.
- **Implementation:**
    - Uses **TF-IDF** (Term Frequency-Inverse Document Frequency) vectors stored in `article_tfidf` table.
    - When a user likes an article, the system identifies key terms from that article.
    - It runs a SQL query to find *other* articles that share the same high-weight terms.
    - Scores are calculated by summing the weights of matching terms.

### 2. User-User Collaborative Filtering (User-CF)
**File:** `web/collaborative_user.php`
- **Concept:** "Users who liked this also liked..."
- **Implementation:**
    - Finds other users who have liked the same articles as the current user.
    - **Metrics:** Supports multiple similarity measures:
        - **Cosine Similarity**: Measures the cosine of the angle between two user vectors.
        - **Pearson Correlation**: Measures the linear correlation between user ratings (centering the data).
    - **Note:** Relies on `user_similarity` table populated by `scripts/build_similarities.py`.

### 3. Item-Item Collaborative Filtering (Item-CF)
**File:** `web/collaborative_item.php`
- **Concept:** Recommends items that are frequently liked together with items you like.
- **Implementation:**
    - Analyzes patterns in the `user_likes` table.
    - **Metrics:** Supports multiple similarity measures:
        - **Cosine Similarity**: Measures vector similarity between items.
        - **Jaccard Similarity**: Measures the ratio of users who liked both items to users who liked either (Intersection over Union).
    - **Note:** Relies on `item_similarity` table populated by `scripts/build_similarities.py`.

### 4. Hybrid Recommender
**File:** `web/hybrid_recommend.php`
- **Concept:** Combines the strengths of all above methods to improve accuracy and coverage.
- **Implementation:**
    - Calculates scores from **Content-Based**, **User-CF**, and **Item-CF** independently.
    - Normalizes scores to a 0-1 scale.
    - Computes a weighted average: `FinalScore = (w_cb * CB) + (w_user * UserCF) + (w_item * ItemCF)`.
    - Weights are user-configurable via the UI (Balanced, CB-Heavy, or CF-Heavy).

### 5. Cold Start Strategy
- **Problem:** New users have no history (Likes = 0), causing personalized algorithms to fail.
- **Solution:** The system detects empty profiles and automatically falls back to:
    - **Popular Articles**: Most liked articles across the platform.
    - **Recent Articles**: The newest published content.

---

## 📂 Project Structure

### Backend (PHP) - `web/`
| File | Description |
|------|-------------|
| `index.php` | Main entry point. Serves the HTML shell and frontend logic. |
| `auth.php` | Handles User Registration, Login, and Session management. |
| `db.php` | Database connection singleton (`PDO`) and JSON response helpers. |
| `config.php` | Configuration constants (DB credentials, Host). |
| `articles.php` | API to fetching article lists and handling Like/Unlike actions. |
| `recommend.php` | API endpoint for **Content-Based** recommendations. |
| `collaborative_user.php` | API endpoint for **User-User CF** recommendations. |
| `collaborative_item.php` | API endpoint for **Item-Item CF** recommendations. |
| `hybrid_recommend.php` | API endpoint for **Hybrid** recommendations. |
| `evaluate.php` | Calculates simulated metrics (Precision/Recall). |

### Frontend (JS/CSS) - `web/`
| File | Description |
|------|-------------|
| `app.js` | Core application logic. SPAs (Single Page Application) style routing, API calls (`fetch`), DOM manipulation for rendering articles, and state management. |
| `styles.css` | Global styling. Implements the dark theme, responsive grid, and tab navigation. |

### Database Scripts - `scripts/` & Root
| File | Description |
|------|-------------|
| `scripts/build_similarities.py` | **Crucial Script**. Calculates User-User (Cosine) and Item-Item (Cosine, Jaccard) similarity matrices and saves them to the DB. Run this periodically. |
| `data/sample_articles.csv` | Source data for articles. |
| `schema.sql` | SQL schema for creating tables (`users`, `articles`, `user_likes`, `article_tfidf`, `user_similarity`, `item_similarity`). |

---

## 🗄️ Database Schema
- **`users`**: User credentials and metadata.
- **`articles`**: News content (title, body, image_url, etc.).
- **`user_likes`**: Join table recording which user liked which article (`user_id`, `article_id`).
- **`article_tfidf`**: Sparse matrix storing term weights for Content-Based filtering.
- **`user_similarity`**: Pre-computed similarity scores between users.
- **`item_similarity`**: Pre-computed similarity scores between articles.

---

## 🛠️ Setup & Maintenance

1. **Database Setup**: Import `schema.sql` (and `schema_cf.sql`) into MySQL database `news_recommender`.
2. **Configuration**: Update `web/config.php` with your DB credentials.
3. **Training Models**:
   - If you add new articles or users, run the python script to update the CF models:
     ```bash
     python scripts/build_similarities.py --config web/config.php --include_jaccard
     ```
   - For Content-Based updates, you would typically run a Python script (not included in this clean set) to update `article_tfidf`.

## 🧪 Testing/Debugging
- **Check Logs**: If an API returns error, check PHP error logs or use the Browser Console (Network Tab).
- **Cold Start**: Create a new user to test "Popular" fallback.
- **Hybrid Weights**: Use the UI buttons to verify that changing weights alters recommendation order.
