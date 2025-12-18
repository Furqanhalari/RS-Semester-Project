/**
 * News Recommender System - Frontend App
 */

const API = {
  auth: 'auth.php',
  articles: 'articles.php',
  recommend: 'recommend.php',
  userCF: 'collaborative_user.php',
  itemCF: 'collaborative_item.php',
  hybrid: 'hybrid_recommend.php',
  evaluate: 'evaluate.php'
};

let currentUser = null;
let userLikes = new Set();
let currentTab = 'content-based';
let cfSimilarity = { user: 'cosine', item: 'cosine' };
let hybridWeights = 'balanced';

// ==================== INITIALIZATION ====================

document.addEventListener('DOMContentLoaded', () => {
  checkSession();
  setupEventListeners();
});

function setupEventListeners() {
  // Auth form
  document.getElementById('auth-form').addEventListener('submit', handleAuth);
  document.getElementById('auth-toggle-link').addEventListener('click', toggleAuthMode);
  document.getElementById('logout-btn').addEventListener('click', logout);

  // Tab navigation
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tab));
  });

  // Algorithm selectors
  document.addEventListener('click', (e) => {
    if (e.target.matches('[data-similarity]')) {
      const parent = e.target.closest('.section');
      parent.querySelectorAll('[data-similarity]').forEach(b => b.classList.remove('active'));
      e.target.classList.add('active');
      
      if (currentTab === 'user-cf') {
        cfSimilarity.user = e.target.dataset.similarity;
        loadUserCFRecommendations();
      } else if (currentTab === 'item-cf') {
        cfSimilarity.item = e.target.dataset.similarity;
        loadItemCFRecommendations();
      }
    }
    
    if (e.target.matches('[data-weights]')) {
      const parent = e.target.closest('.section');
      parent.querySelectorAll('[data-weights]').forEach(b => b.classList.remove('active'));
      e.target.classList.add('active');
      hybridWeights = e.target.dataset.weights;
      loadHybridRecommendations();
    }
  });
}

// ==================== AUTH ====================

let isLoginMode = true;

function toggleAuthMode() {
  isLoginMode = !isLoginMode;
  document.getElementById('auth-title').textContent = isLoginMode ? 'Welcome Back' : 'Create Account';
  document.getElementById('auth-submit').querySelector('span').textContent = isLoginMode ? 'Sign In' : 'Sign Up';
  document.getElementById('auth-toggle-text').textContent = isLoginMode ? "Don't have an account?" : 'Already have an account?';
  document.getElementById('auth-toggle-link').textContent = isLoginMode ? 'Create account' : 'Login';
}

async function checkSession() {
  try {
    const res = await fetch(API.auth + '?action=session', {
      method: 'POST'
    });
    const data = await res.json();
    if (data.user) {
      currentUser = data.user;
      showMainApp();
    } else {
      showAuthSection();
    }
  } catch (err) {
    console.error('Session check failed:', err);
    showAuthSection();
  }
}

async function handleAuth(e) {
  e.preventDefault();
  const email = document.getElementById('email').value.trim();
  const password = document.getElementById('password').value;
  
  if (!email || !password) {
    showToast('Please enter email and password', 'error');
    return;
  }

  const action = isLoginMode ? 'login' : 'register';
  const payload = { email, password };
  
  // Add name for registration
  if (!isLoginMode) {
    const name = email.split('@')[0]; // Use email prefix as name, or add a name field
    payload.name = name;
  }

  try {
    const res = await fetch(API.auth + '?action=' + action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    
    const data = await res.json();
    
    if (res.ok) {
      if (action === 'register') {
        showToast('Account created! Please log in.', 'success');
        // Switch to login mode
        if (!isLoginMode) {
          toggleAuthMode();
        }
        // Fill email if possible (optional UX improvement)
        // document.getElementById('email').value = email; 
        // document.getElementById('password').value = '';
      } else {
        // Login successful
        if (data.user) {
          currentUser = data.user;
          showToast('Welcome back!', 'success');
          showMainApp();
        } else {
           showToast(data.message || 'Authentication failed', 'error');
        }
      }
    } else {
      showToast(data.message || 'Authentication failed', 'error');
    }
  } catch (err) {
    console.error('Auth error:', err);
    showToast('Network error', 'error');
  }
}

async function logout() {
  try {
    await fetch(API.auth + '?action=logout', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' }
    });
    currentUser = null;
    userLikes.clear();
    showAuthSection();
    showToast('Logged out', 'success');
  } catch (err) {
    console.error('Logout error:', err);
    showToast('Logout failed', 'error');
  }
}

function showAuthSection() {
  document.getElementById('auth-section').style.display = 'flex';
  document.getElementById('main-app').style.display = 'none';
  document.body.classList.add('auth-mode');
}

function showMainApp() {
  document.getElementById('auth-section').style.display = 'none';
  document.getElementById('main-app').style.display = 'block';
  document.body.classList.remove('auth-mode');
  document.getElementById('user-email').textContent = currentUser.email;
  
  loadUserLikes();
  loadStats();
  loadTabContent(currentTab);
}

// ==================== TABS ====================

function switchTab(tab) {
  currentTab = tab;
  
  document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.tab === tab);
  });
  
  document.querySelectorAll('.tab-content').forEach(content => {
    content.style.display = 'none';
  });
  document.getElementById('tab-' + tab).style.display = 'block';
  
  updateAlgorithmStat(tab);
  loadTabContent(tab);
}

function loadTabContent(tab) {
  switch(tab) {
    case 'content-based':
      loadCBRecommendations();
      break;
    case 'user-cf':
      loadUserCFRecommendations();
      break;
    case 'item-cf':
      loadItemCFRecommendations();
      break;
    case 'hybrid':
      loadHybridRecommendations();
      break;
    case 'evaluate':
      loadEvaluation();
      break;
    case 'all-articles':
      loadAllArticles();
      break;
  }
}

function updateAlgorithmStat(tab) {
  const labels = {
    'content-based': 'CB',
    'user-cf': 'U-CF',
    'item-cf': 'I-CF',
    'hybrid': 'Hybrid',
    'evaluate': 'Eval',
    'all-articles': 'Browse'
  };
  document.getElementById('stat-algorithm').textContent = labels[tab] || 'CB';
}

// ==================== DATA LOADING ====================

async function loadUserLikes() {
  try {
    const res = await fetch(API.articles + '?action=user_likes&user_id=' + currentUser.id);
    const data = await res.json();
    userLikes = new Set(data.likes || []);
  } catch (err) {
    console.error('Failed to load likes:', err);
  }
}

async function loadStats() {
  try {
    const res = await fetch(API.articles + '?action=stats&user_id=' + currentUser.id);
    const data = await res.json();
    document.getElementById('stat-articles').textContent = data.total_articles || 0;
    document.getElementById('stat-likes').textContent = data.user_likes || 0;
    document.getElementById('stat-views').textContent = data.user_views || 0;
  } catch (err) {
    console.error('Failed to load stats:', err);
  }
}

async function loadCBRecommendations() {
  const container = document.getElementById('cb-articles');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Loading...</p></div>';
  
  try {
    const res = await fetch(API.recommend + '?user_id=' + currentUser.id + '&limit=12');
    const data = await res.json();
    renderArticles(container, data.recommendations || [], 'cb');
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to load recommendations</p></div>';
  }
}

async function loadUserCFRecommendations() {
  const container = document.getElementById('user-cf-articles');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Loading...</p></div>';
  
  try {
    const res = await fetch(`${API.userCF}?user_id=${currentUser.id}&limit=12&similarity=${cfSimilarity.user}`);
    const data = await res.json();
    renderArticles(container, data.recommendations || [], 'user-cf');
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to load User-CF recommendations</p></div>';
  }
}

async function loadItemCFRecommendations() {
  const container = document.getElementById('item-cf-articles');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Loading...</p></div>';
  
  try {
    const res = await fetch(`${API.itemCF}?user_id=${currentUser.id}&limit=12&similarity=${cfSimilarity.item}`);
    const data = await res.json();
    renderArticles(container, data.recommendations || [], 'item-cf');
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to load Item-CF recommendations</p></div>';
  }
}

async function loadHybridRecommendations() {
  const container = document.getElementById('hybrid-articles');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Loading...</p></div>';
  
  const weights = {
    balanced: { cb: 0.33, user_cf: 0.33, item_cf: 0.34 },
    'cb-heavy': { cb: 0.6, user_cf: 0.2, item_cf: 0.2 },
    'cf-heavy': { cb: 0.2, user_cf: 0.4, item_cf: 0.4 }
  };
  
  const w = weights[hybridWeights];
  
  try {
    const res = await fetch(`${API.hybrid}?user_id=${currentUser.id}&limit=12&w_cb=${w.cb}&w_user_cf=${w.user_cf}&w_item_cf=${w.item_cf}`);
    const data = await res.json();
    renderArticles(container, data.recommendations || [], 'hybrid');
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to load Hybrid recommendations</p></div>';
  }
}

async function loadAllArticles() {
  const container = document.getElementById('all-articles');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Loading...</p></div>';
  
  try {
    const res = await fetch(API.articles + '?action=list&limit=50');
    const data = await res.json();
    renderArticles(container, data.articles || [], 'all');
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to load articles</p></div>';
  }
}

// ==================== EVALUATION ====================

async function loadEvaluation() {
  const container = document.getElementById('eval-results');
  container.innerHTML = '<div class="loading-state"><div class="loading-spinner"></div><p>Computing metrics...</p></div>';
  
  try {
    const res = await fetch(`${API.evaluate}?user_id=${currentUser.id}&k=10`);
    const data = await res.json();
    renderEvaluation(container, data);
  } catch (err) {
    container.innerHTML = '<div class="empty-state"><p>Failed to compute evaluation metrics</p></div>';
  }
}

function renderEvaluation(container, data) {
  if (!data.metrics) {
    container.innerHTML = '<div class="empty-state"><p>No evaluation data available</p></div>';
    return;
  }

  const algorithms = ['content_based', 'user_cf', 'item_cf', 'hybrid'];
  const labels = {
    content_based: 'Content-Based',
    user_cf: 'User-User CF',
    item_cf: 'Item-Item CF',
    hybrid: 'Hybrid'
  };

  let html = '<div class="eval-grid">';
  
  algorithms.forEach(algo => {
    const m = data.metrics[algo] || {};
    html += `
      <div class="eval-card">
        <h3 class="eval-algo-title">${labels[algo]}</h3>
        <div class="eval-metrics">
          <div class="metric-row">
            <span class="metric-label">Precision@${data.k || 10}</span>
            <span class="metric-value">${(m.precision * 100 || 0).toFixed(1)}%</span>
          </div>
          <div class="metric-row">
            <span class="metric-label">Recall@${data.k || 10}</span>
            <span class="metric-value">${(m.recall * 100 || 0).toFixed(1)}%</span>
          </div>
          <div class="metric-row">
            <span class="metric-label">F1 Score</span>
            <span class="metric-value">${(m.f1 * 100 || 0).toFixed(1)}%</span>
          </div>
          <div class="metric-row">
            <span class="metric-label">Coverage</span>
            <span class="metric-value">${(m.coverage * 100 || 0).toFixed(1)}%</span>
          </div>
          <div class="metric-row">
            <span class="metric-label">Diversity</span>
            <span class="metric-value">${(m.diversity * 100 || 0).toFixed(1)}%</span>
          </div>
        </div>
      </div>
    `;
  });

  html += '</div>';
  
  // Add comparison chart
  html += `
    <div class="eval-summary">
      <h3>Algorithm Comparison</h3>
      <p class="eval-note">Best performing algorithm: <strong>${data.best_algorithm || 'N/A'}</strong></p>
      <p class="eval-note">Based on F1 score with k=${data.k || 10} recommendations</p>
    </div>
  `;

  container.innerHTML = html;
}

// ==================== RENDERING ====================

const placeholderImg = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" width="400" height="200" viewBox="0 0 400 200"%3E%3Crect fill="%231e293b" width="400" height="200"/%3E%3Ctext fill="%2364748b" font-family="sans-serif" font-size="16" x="50%25" y="50%25" text-anchor="middle" dy=".3em"%3ENo Image%3C/text%3E%3C/svg%3E';

function handleImageError(img) {
  if (img.src !== placeholderImg) {
    img.src = placeholderImg;
    img.onerror = null; // Prevent infinite loop
  }
}

// Make it global so inline onclick can see it
window.handleImageError = handleImageError;

function renderArticles(container, articles, source) {
  if (!articles.length) {
    container.innerHTML = `
      <div class="empty-state">
        <p>No articles found</p>
        <p style="font-size:0.875rem;margin-top:8px;">Like some articles in "All Articles" to get recommendations!</p>
      </div>
    `;
    return;
  }
  
  container.innerHTML = articles.map(article => {
    const articleId = parseInt(article.id, 10);
    const isLiked = userLikes.has(articleId);
    const score = article.score ? (article.score * 100).toFixed(1) : null;
    
    // Ensure URL is safe
    const safeUrl = article.hero_image_url ? encodeURI(article.hero_image_url) : '';
    
    return `
      <article class="article-card" data-id="${articleId}">
        <div class="article-image-container">
          <img 
            src="${safeUrl}" 
            class="article-image" 
            alt="Article Image"
            loading="lazy"
            onerror="handleImageError(this)"
          >
          <div class="article-overlay">
            <span class="article-source">${escapeHtml(article.source)}</span>
            <span class="article-date">${formatDate(article.published_at)}</span>
          </div>
        </div>
        <div class="article-content">
          <h3 class="article-title">${escapeHtml(article.title)}</h3>
          
          <div class="article-body-container">
            <p class="article-excerpt">${escapeHtml(truncate(article.body, 100))}</p>
            <div class="article-full" style="display:none; white-space: pre-wrap; margin-bottom: 1rem; color: #cbd5e1;">${escapeHtml(article.body)}</div>
            <button class="read-more-btn" onclick="toggleReadMore(${articleId}, this)" style="
              background: rgba(59, 130, 246, 0.1); 
              border: 1px solid #3b82f6; 
              color: #60a5fa; 
              cursor: pointer; 
              padding: 6px 12px; 
              border-radius: 6px;
              font-size: 0.8rem; 
              margin-top: 0.5rem;
              display: inline-block;
              transition: all 0.2s;
            " onmouseover="this.style.background='rgba(59, 130, 246, 0.2)'" onmouseout="this.style.background='rgba(59, 130, 246, 0.1)'">Read More</button>
          </div>

          <div class="article-footer">
            ${score ? `<span class="article-score">Score: <span class="score-value">${score}%</span></span>` : '<span></span>'}
            <button class="like-btn ${isLiked ? 'liked' : ''}" onclick="toggleLike(${article.id}, this)">
              ${isLiked ? '❤️' : '🤍'}
            </button>
          </div>
        </div>
      </article>
    `;
  }).join('');
}

// Make globally available
window.toggleReadMore = function(id, btn) {
    const card = btn.closest('.article-content');
    const full = card.querySelector('.article-full');
    const excerpt = card.querySelector('.article-excerpt');
    
    if (full.style.display === 'none') {
        full.style.display = 'block';
        excerpt.style.display = 'none';
        btn.textContent = 'Show Less';
        trackView(id);
    } else {
        full.style.display = 'none';
        excerpt.style.display = 'block';
        btn.textContent = 'Read More';
    }
};

const viewedArticles = new Set();
async function trackView(id) {
    if (viewedArticles.has(id)) return;
    viewedArticles.add(id);
    
    try {
        await fetch(API.articles, {
            method: 'POST',
            body: JSON.stringify({
                action: 'view',
                user_id: currentUser.id,
                article_id: id
            })
        });
        // Update stats locally
        const statEl = document.getElementById('stat-views');
        if (statEl) {
            statEl.textContent = parseInt(statEl.textContent || '0') + 1;
        }
    } catch (e) {
        console.error('Track view failed', e);
    }
}

// ==================== ACTIONS ====================

async function toggleLike(articleId, btn) {
  const isLiked = userLikes.has(articleId);
  const action = isLiked ? 'unlike' : 'like';
  
  try {
    const res = await fetch(API.articles, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        action: action,
        user_id: currentUser.id,
        article_id: articleId
      })
    });
    
    const data = await res.json();
    
    if (data.success) {
      if (isLiked) {
        userLikes.delete(articleId);
        btn.classList.remove('liked');
        btn.innerHTML = '🤍';
      } else {
        userLikes.add(articleId);
        btn.classList.add('liked');
        btn.innerHTML = '❤️';
      }
      
      document.getElementById('stat-likes').textContent = userLikes.size;
      showToast(isLiked ? 'Removed from likes' : 'Added to likes', 'success');
    }
  } catch (err) {
    showToast('Failed to update like', 'error');
  }
}

// ==================== UTILITIES ====================

function escapeHtml(str) {
  if (!str) return '';
  const div = document.createElement('div');
  div.textContent = str;
  return div.innerHTML;
}

function truncate(str, len) {
  if (!str) return '';
  return str.length > len ? str.substring(0, len) + '...' : str;
}

function formatDate(dateStr) {
  if (!dateStr) return '';
  const date = new Date(dateStr);
  return date.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function showToast(message, type = 'info') {
  const container = document.getElementById('toast-container');
  const toast = document.createElement('div');
  toast.className = `toast ${type}`;
  toast.textContent = message;
  container.appendChild(toast);
  
  setTimeout(() => toast.remove(), 3000);
}
