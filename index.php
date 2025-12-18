<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>News Recommender System</title>
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <div id="toast-container"></div>

  <section id="auth-section" class="auth-section">
    <div class="auth-card">
      <div class="auth-header">
        <div class="auth-icon">📰</div>
        <h1 id="auth-title">Welcome Back</h1>
        <p class="auth-subtitle">Sign in to access your personalized news feed</p>
      </div>
      
      <form id="auth-form">
        <div class="form-group">
          <label for="email">Email Address</label>
          <input type="email" id="email" required placeholder="you@example.com">
        </div>
        <div class="form-group">
          <label for="password">Password</label>
          <input type="password" id="password" required placeholder="Enter your password">
        </div>
        
        <div class="form-options">
          <label class="checkbox-label">
            <input type="checkbox" id="remember">
            <span>Remember me</span>
          </label>
          <a href="#" class="forgot-link">Forgot password?</a>
        </div>
        
        <button type="submit" id="auth-submit" class="btn-primary">
          <span>Sign In</span>
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
            <path d="M6 12L10 8L6 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
          </svg>
        </button>
      </form>
      
      <div class="auth-divider">
        <span>or</span>
      </div>
      
      <p class="auth-toggle">
        <span id="auth-toggle-text">Don't have an account?</span>
        <a href="#" id="auth-toggle-link">Create account</a>
      </p>
    </div>
  </section>

  <!-- Main App -->
  <main id="main-app" style="display:none;">
    <header class="app-header">
      <div class="header-left">
        <h1>📰 News Recommender</h1>
      </div>
      <div class="header-right">
        <span id="user-email" class="user-email"></span>
        <button id="logout-btn" class="btn-secondary">Logout</button>
      </div>
    </header>

    <!-- Stats Bar -->
    <div class="stats-bar">
      <div class="stat-item">
        <div class="stat-icon">📚</div>
        <div class="stat-info">
          <span class="stat-value" id="stat-articles">0</span>
          <span class="stat-label">Articles</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">❤️</div>
        <div class="stat-info">
          <span class="stat-value" id="stat-likes">0</span>
          <span class="stat-label">Likes</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">👁️</div>
        <div class="stat-info">
          <span class="stat-value" id="stat-views">0</span>
          <span class="stat-label">Views</span>
        </div>
      </div>
      <div class="stat-item">
        <div class="stat-icon">🤖</div>
        <div class="stat-info">
          <span class="stat-value" id="stat-algorithm">CB</span>
          <span class="stat-label">Algorithm</span>
        </div>
      </div>
    </div>

    <!-- Tab Navigation -->
    <nav class="tab-nav">
      <button class="tab-btn active" data-tab="content-based">
        <span class="tab-icon">🎯</span>
        Content-Based
      </button>
      <button class="tab-btn" data-tab="user-cf">
        <span class="tab-icon">👥</span>
        User-User CF
      </button>
      <button class="tab-btn" data-tab="item-cf">
        <span class="tab-icon">🔗</span>
        Item-Item CF
      </button>
      <button class="tab-btn" data-tab="hybrid">
        <span class="tab-icon">⚡</span>
        Hybrid
      </button>
      <button class="tab-btn" data-tab="evaluate">
        <span class="tab-icon">📊</span>
        Evaluate
      </button>
      <button class="tab-btn" data-tab="all-articles">
        <span class="tab-icon">📰</span>
        All Articles
      </button>
    </nav>

    <!-- Tab Contents -->
    <div class="tab-contents">
      <!-- Content-Based Tab -->
      <div id="tab-content-based" class="tab-content section active">
        <div class="section-header">
          <div>
            <h2>Content-Based Recommendations</h2>
            <p class="section-desc">Articles similar to what you've liked, using TF-IDF similarity</p>
          </div>
        </div>
        <div id="cb-articles" class="articles-grid"></div>
      </div>

      <!-- User-CF Tab -->
      <div id="tab-user-cf" class="tab-content section">
        <div class="section-header">
          <div>
            <h2>User-User Collaborative Filtering</h2>
            <p class="section-desc">Articles liked by users similar to you</p>
          </div>
          <div class="algo-options">
            <button class="algo-btn active" data-similarity="cosine">Cosine</button>
            <button class="algo-btn" data-similarity="pearson">Pearson</button>
          </div>
        </div>
        <div id="user-cf-articles" class="articles-grid"></div>
      </div>

      <!-- Item-CF Tab -->
      <div id="tab-item-cf" class="tab-content section">
        <div class="section-header">
          <div>
            <h2>Item-Item Collaborative Filtering</h2>
            <p class="section-desc">Articles similar to your liked items based on co-occurrence</p>
          </div>
          <div class="algo-options">
            <button class="algo-btn active" data-similarity="cosine">Cosine</button>
            <button class="algo-btn" data-similarity="jaccard">Jaccard</button>
          </div>
        </div>
        <div id="item-cf-articles" class="articles-grid"></div>
      </div>

      <!-- Hybrid Tab -->
      <div id="tab-hybrid" class="tab-content section">
        <div class="section-header">
          <div>
            <h2>Hybrid Recommendations</h2>
            <p class="section-desc">Combining CB + User-CF + Item-CF with configurable weights</p>
          </div>
          <div class="algo-options">
            <button class="algo-btn active" data-weights="balanced">Balanced (33/33/34)</button>
            <button class="algo-btn" data-weights="cb-heavy">CB Heavy (60/20/20)</button>
            <button class="algo-btn" data-weights="cf-heavy">CF Heavy (20/40/40)</button>
          </div>
        </div>
        <div id="hybrid-articles" class="articles-grid"></div>
      </div>

      <!-- Evaluate Tab -->
      <div id="tab-evaluate" class="tab-content section">
        <div class="section-header">
          <div>
            <h2>Algorithm Evaluation</h2>
            <p class="section-desc">Compare recommendation algorithms using Precision, Recall, F1, Coverage, and Diversity</p>
          </div>
        </div>
        <div id="eval-results" class="eval-container"></div>
      </div>

      <!-- All Articles Tab -->
      <div id="tab-all-articles" class="tab-content section">
        <div class="section-header">
          <div>
            <h2>All Articles</h2>
            <p class="section-desc">Browse and like articles to train the recommender</p>
          </div>
        </div>
        <div id="all-articles" class="articles-grid"></div>
      </div>
    </div>
  </main>

  <script src="app.js?v=<?php echo time(); ?>"></script>
</body>
</html>