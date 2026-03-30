/**
 * Loader Component - Animated loading screen
 */

const loaderComponent = {
  progress: 0,
  isLoaded: false,

  /**
   * Initialize the loader
   */
  init() {
    this.createLoader();
    this.trackResources();
  },

  /**
   * Create loader HTML
   */
  createLoader() {
    const loader = document.createElement('div');
    loader.id = 'page-loader';
    loader.className = 'loader-overlay';
    loader.setAttribute('role', 'progressbar');
    loader.setAttribute('aria-valuenow', '0');
    loader.setAttribute('aria-valuemin', '0');
    loader.setAttribute('aria-valuemax', '100');
    loader.setAttribute('aria-label', 'Sayfa yükleniyor');

    loader.innerHTML = `
      <div class="loader-content">
        <!-- Animated Logo -->
        <div class="loader-logo-container">
          <img src="./img/logo.svg" alt="Öz Diyarbakır Pastanesi" class="loader-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
          <div class="loader-logo-fallback" style="display:none;">
            <span class="material-symbols-outlined" style="font-size: 160px; color: var(--color-primary);">bakery_dining</span>
          </div>
        </div>
        
        <!-- Progress -->
        <div class="loader-progress">
          <div class="loader-progress-bar" id="loader-progress-bar"></div>
        </div>
        
        <!-- Text -->
        <p class="loader-text" id="loader-text">Hazırlanıyor...</p>
      </div>
    `;

    // Add enhanced styles
    const style = document.createElement('style');
    style.textContent = `
      .loader-content {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 2rem;
      }
      
      .loader-logo-container {
        position: relative;
      }
      
      .loader-logo-fallback {
        width: 280px;
        height: 280px;
        display: flex;
        align-items: center;
        justify-content: center;
        animation: logoAnimation 2s ease-in-out infinite;
      }
      
      /* Enhanced logo animation */
      @keyframes logoAnimation {
        0%, 100% {
          transform: scale(1) rotate(0deg);
          filter: drop-shadow(0 0 20px rgba(236, 109, 19, 0.3));
        }
        25% {
          transform: scale(1.1) rotate(-5deg);
          filter: drop-shadow(0 0 30px rgba(236, 109, 19, 0.5));
        }
        50% {
          transform: scale(1) rotate(0deg);
          filter: drop-shadow(0 0 20px rgba(236, 109, 19, 0.3));
        }
        75% {
          transform: scale(1.1) rotate(5deg);
          filter: drop-shadow(0 0 30px rgba(236, 109, 19, 0.5));
        }
      }
      
      /* Shimmer effect on progress bar */
      .loader-progress-bar {
        position: relative;
        overflow: hidden;
      }
      
      .loader-progress-bar::after {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(
          90deg,
          transparent,
          rgba(255, 255, 255, 0.3),
          transparent
        );
        animation: shimmer 1.5s infinite;
      }
      
      @keyframes shimmer {
        100% {
          left: 100%;
        }
      }
      
      /* Pulsing text */
      .loader-text {
        animation: textPulse 1.5s ease-in-out infinite;
      }
      
      @keyframes textPulse {
        0%, 100% { opacity: 0.7; }
        50% { opacity: 1; }
      }
      
      /* Background particles */
      .loader-overlay::before {
        content: '';
        position: absolute;
        inset: 0;
        background: 
          radial-gradient(circle at 20% 80%, rgba(236, 109, 19, 0.1) 0%, transparent 50%),
          radial-gradient(circle at 80% 20%, rgba(154, 108, 76, 0.1) 0%, transparent 50%);
        pointer-events: none;
      }
    `;

    document.head.appendChild(style);
    document.body.prepend(loader);
  },

  /**
   * Track resource loading
   */
  trackResources() {
    const images = Array.from(document.images);
    const totalResources = images.length + 2; // +2 for fonts and scripts
    let loadedResources = 0;

    const updateProgress = () => {
      loadedResources++;
      this.progress = Math.min(90, Math.round((loadedResources / totalResources) * 90));
      this.updateUI();
    };

    // Track images
    images.forEach(img => {
      if (img.complete) {
        updateProgress();
      } else {
        img.addEventListener('load', updateProgress);
        img.addEventListener('error', updateProgress);
      }
    });

    // Track fonts
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(updateProgress);
    } else {
      setTimeout(updateProgress, 500);
    }

    // Track DOM ready
    if (document.readyState === 'complete') {
      updateProgress();
    } else {
      window.addEventListener('load', updateProgress);
    }

    // Minimum display time + completion
    const minTime = 800; // Quick loader - don't block user
    const startTime = Date.now();

    const checkComplete = () => {
      const elapsed = Date.now() - startTime;
      if (elapsed < minTime) {
        setTimeout(() => {
          this.progress = 100;
          this.updateUI();
          setTimeout(() => this.hide(), 400);
        }, minTime - elapsed);
      } else {
        this.progress = 100;
        this.updateUI();
        setTimeout(() => this.hide(), 400);
      }
    };

    // Wait for window load event
    if (document.readyState === 'complete') {
      setTimeout(checkComplete, 500);
    } else {
      window.addEventListener('load', () => {
        setTimeout(checkComplete, 500);
      });
    }
  },

  /**
   * Update loader UI
   */
  updateUI() {
    const progressBar = document.getElementById('loader-progress-bar');
    const loaderText = document.getElementById('loader-text');
    const loader = document.getElementById('page-loader');

    if (progressBar) {
      progressBar.style.width = `${this.progress}%`;
    }

    if (loaderText) {
      // Get language from localStorage or URL
      const urlParams = new URLSearchParams(window.location.search);
      const lang = urlParams.get('lang') || localStorage.getItem('lang') || 'tr';

      const texts = {
        tr: {
          preparing: 'Hazırlanıyor...',
          loading: 'Lezzetler Yükleniyor...',
          almost: 'Neredeyse Hazır...',
          welcome: 'Hoş Geldiniz!'
        },
        en: {
          preparing: 'Preparing...',
          loading: 'Loading Flavors...',
          almost: 'Almost Ready...',
          welcome: 'Welcome!'
        },
        de: {
          preparing: 'Vorbereitung...',
          loading: 'Aromen werden geladen...',
          almost: 'Fast Fertig...',
          welcome: 'Willkommen!'
        }
      };

      const t = texts[lang] || texts.tr;

      if (this.progress < 30) {
        loaderText.textContent = t.preparing;
      } else if (this.progress < 60) {
        loaderText.textContent = t.loading;
      } else if (this.progress < 90) {
        loaderText.textContent = t.almost;
      } else {
        loaderText.textContent = t.welcome;
      }
    }

    if (loader) {
      loader.setAttribute('aria-valuenow', this.progress.toString());
    }
  },

  /**
   * Hide the loader
   */
  hide() {
    const loader = document.getElementById('page-loader');
    if (loader && !this.isLoaded) {
      this.isLoaded = true;
      loader.classList.add('loaded');

      // Enable scrolling
      document.body.style.overflow = '';

      // Remove loader after animation
      setTimeout(() => {
        loader.remove();
      }, 500);

      // Dispatch event
      window.dispatchEvent(new CustomEvent('loaderComplete'));
    }
  },

  /**
   * Force show loader (for page transitions)
   */
  show() {
    this.isLoaded = false;
    this.progress = 0;
    this.createLoader();
    document.body.style.overflow = 'hidden';
  }
};

// Export for use in other modules
window.loaderComponent = loaderComponent;
