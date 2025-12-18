# Setup Guide: Personalized News Recommender System

## ✅ Your Code is Correct!

Your implementation includes all required features:
- ✅ User authentication with bcrypt password hashing
- ✅ Clean PHP frontend with modern UI
- ✅ MySQL database with proper schema
- ✅ Content-based TF-IDF recommender system
- ✅ Dynamic recommendations that update when users like articles
- ✅ Scalable architecture for handling large datasets

## Step-by-Step Setup Instructions

### Prerequisites
1. **XAMPP** installed (includes Apache, MySQL, PHP)
2. **Python 3.8+** installed
3. **Git** (optional, if cloning)

---

### Step 1: Start XAMPP Services

1. Open **XAMPP Control Panel**
2. Start **Apache** (for PHP)
3. Start **MySQL** (for database)

---

### Step 2: Set Up Database

1. Open **phpMyAdmin** (usually at `http://localhost/phpmyadmin`)
2. Click **"New"** to create a database (or use SQL tab)
3. Import the schema:
   - Click on **"SQL"** tab
   - Copy and paste the entire contents of `schema.sql`
   - Click **"Go"** to execute
   
   OR use command line:
   ```bash
   mysql -u root -p < schema.sql
   ```
   (Press Enter if password is empty)

This creates:
- Database: `news_recommender`
- Tables: `users`, `articles`, `user_likes`, `user_clicks`, `article_tfidf`
- Sample articles (6 articles)

---

### Step 3: Configure PHP Backend

1. **Check your folder structure:**
   - Your project is at: `C:\Users\amanh\OneDrive\Desktop\RS`
   - XAMPP serves from: `C:\xampp\htdocs\`

2. **Option A: Copy to htdocs (Recommended)**
   ```powershell
   # Copy entire RS folder to htdocs
   xcopy "C:\Users\amanh\OneDrive\Desktop\RS" "C:\xampp\htdocs\RS" /E /I
   ```

3. **Option B: Use symlink (Advanced)**
   ```powershell
   # Run PowerShell as Administrator
   New-Item -ItemType SymbolicLink -Path "C:\xampp\htdocs\RS" -Target "C:\Users\amanh\OneDrive\Desktop\RS"
   ```

4. **Update `web/config.php`:**
   - Open `web/config.php`
   - Update `BASE_URL` to match your setup:
     ```php
     define('BASE_URL', 'http://localhost/RS/web');
     ```
   - Verify database credentials match your MySQL:
     ```php
     define('DB_USER', 'root');      // Usually 'root'
     define('DB_PASSWORD', '');      // Usually empty for XAMPP
     ```

---

### Step 4: Build TF-IDF Vectors (Python)

This step computes TF-IDF vectors for articles and stores them in MySQL.

1. **Open PowerShell/Terminal** in your project folder:
   ```powershell
   cd C:\Users\amanh\OneDrive\Desktop\RS
   ```

2. **Create Python virtual environment:**
   ```powershell
   cd scripts
   python -m venv venv
   ```

3. **Activate virtual environment:**
   ```powershell
   # Windows PowerShell
   .\venv\Scripts\Activate.ps1
   
   # If you get an execution policy error, run:
   Set-ExecutionPolicy -ExecutionPolicy RemoteSigned -Scope CurrentUser
   ```

4. **Install Python dependencies:**
   ```powershell
   pip install -r requirements.txt
   ```

5. **Run TF-IDF builder:**
   ```powershell
   python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv
   ```

   Expected output:
   ```
   Upserting articles...
   Clearing article_tfidf...
   Inserting TF-IDF weights...
   Done.
   ```

   This populates the `article_tfidf` table with TF-IDF weights for recommendations.

---

### Step 5: Access the Application

1. **Open your browser** and navigate to:
   ```
   http://localhost/RS/web/
   ```
   (Adjust URL if you used a different folder name)

2. **You should see:**
   - Login/Register form
   - Latest stories section
   - Clean, modern UI

---

### Step 6: Test the System

1. **Register a new account:**
   - Enter name, email, password
   - Click "Sign up"

2. **Browse articles:**
   - Scroll through "Latest stories"
   - Click the **heart icon (♡)** to like articles

3. **View recommendations:**
   - After liking 1-2 articles, check "Recommended for you" section
   - Recommendations update automatically based on your likes

4. **Test login/logout:**
   - Logout and login again
   - Your likes persist

---

## Troubleshooting

### Issue: "Database connection failed"
- **Solution:** Check MySQL is running in XAMPP
- Verify credentials in `web/config.php` match your MySQL setup
- Test connection: `mysql -u root -p` (press Enter for empty password)

### Issue: "404 Not Found" or blank page
- **Solution:** 
  - Verify Apache is running
  - Check `BASE_URL` in `config.php` matches your folder path
  - Try: `http://localhost/RS/web/index.php` directly

### Issue: "No recommendations showing"
- **Solution:** 
  - Make sure you ran `build_tfidf.py` (Step 4)
  - Check `article_tfidf` table has data in phpMyAdmin
  - Like at least 1-2 articles first

### Issue: Python script errors
- **Solution:**
  - Ensure Python 3.8+ is installed: `python --version`
  - Install dependencies: `pip install -r scripts/requirements.txt`
  - Check MySQL connector can connect: verify credentials

### Issue: BASE_URL path issues
- **Solution:**
  - If your folder has spaces, URL-encode them: `%20` for space
  - Example: `http://localhost/personalised%20news%20recommender/web`
  - Or rename folder to remove spaces: `RS` instead of `RS folder`

---

## File Structure Overview

```
RS/
├── data/
│   └── sample_articles.csv          # Sample articles dataset
├── scripts/
│   ├── build_tfidf.py               # TF-IDF computation script
│   └── requirements.txt             # Python dependencies
├── web/
│   ├── index.php                    # Main frontend page
│   ├── auth.php                     # Login/register endpoints
│   ├── articles.php                 # Article listing & likes
│   ├── recommend.php                # Recommendation engine
│   ├── db.php                       # Database helpers
│   ├── config.php                   # Configuration (update this!)
│   ├── app.js                       # Frontend JavaScript
│   └── styles.css                   # Styling
├── schema.sql                       # Database schema
└── README.md                        # Project documentation
```

---

## Adding More Articles

To add more articles:

1. **Add to CSV:**
   - Edit `data/sample_articles.csv`
   - Add rows with: `id,title,body,source,hero_image_url,published_at`

2. **Rebuild TF-IDF:**
   ```powershell
   cd scripts
   .\venv\Scripts\Activate.ps1
   python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv
   ```

3. **Or insert directly via SQL:**
   ```sql
   INSERT INTO articles (title, body, source, hero_image_url, published_at)
   VALUES ('Your Title', 'Your body text...', 'Source Name', 'image_url', NOW());
   ```
   Then rebuild TF-IDF for new articles.

---

## Scaling to Millions of Articles

Your system is designed to scale:

- **Precomputed TF-IDF:** Vectors stored in MySQL, not computed on-the-fly
- **Indexed queries:** Database indexes on `article_tfidf` for fast lookups
- **Efficient storage:** Only non-zero TF-IDF weights stored (sparse representation)
- **Batch processing:** Run `build_tfidf.py` periodically after adding articles

For production:
- Consider running TF-IDF updates in background jobs
- Add caching layer (Redis) for frequently accessed recommendations
- Consider sharding `article_tfidf` table if it grows very large

---

## Security Notes

- ✅ Passwords hashed with bcrypt (`password_hash`)
- ✅ SQL injection prevented (prepared statements)
- ✅ Session security enabled (`httponly`, `strict_mode`)
- ⚠️ For production: Add CSRF protection, rate limiting, HTTPS

---

## Next Steps

1. ✅ System is running
2. ✅ Test with sample data
3. 📝 Add more articles via CSV
4. 🎨 Customize UI (edit `styles.css`)
5. 🚀 Deploy to production server

---

## Quick Reference Commands

```powershell
# Start XAMPP (from Control Panel)
# Apache + MySQL

# Access application
http://localhost/RS/web/

# Rebuild TF-IDF after adding articles
cd scripts
.\venv\Scripts\Activate.ps1
python build_tfidf.py --config ../web/config.php --csv ../data/sample_articles.csv

# Access phpMyAdmin
http://localhost/phpmyadmin
```

---

**Need help?** Check the error messages in browser console (F12) and PHP error logs in `C:\xampp\apache\logs\error.log`

