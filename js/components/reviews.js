/**
 * Reviews Component
 * Müşteri yorumlarını gösterme ve yorum formu (i18n destekli)
 */

const reviewsComponent = {
    reviews: [],
    _cacheTs: 0,

    /** Helper: get translation with fallback */
    _t(key, fallback) {
        if (window.i18n && typeof i18n.t === 'function' && i18n.translations && Object.keys(i18n.translations).length > 0) {
            const val = i18n.t(key);
            return (val && val !== key) ? val : fallback;
        }
        return fallback;
    },

    /**
     * Fetch approved reviews from API (with 5min cache)
     */
    async getReviews() {
        if (this.reviews.length && Date.now() - this._cacheTs < 300000) {
            return this.reviews;
        }

        try {
            const url = CONFIG.api.reviewsEndpoint;
            const response = await fetch(url);
            if (!response.ok) throw new Error('Reviews fetch failed');
            const data = await response.json();
            // API yanıtını frontend formatına dönüştür
            this.reviews = (data.reviews || []).map(r => ({
                name: r.author_name,
                comment: r.content,
                rating: r.rating,
                date: r.created_at
            }));
            this._cacheTs = Date.now();
            return this.reviews;
        } catch (error) {
            // silently fail
            return [];
        }
    },

    /**
     * Submit a new review
     */
    async submitReview(reviewData) {
        try {
            const url = CONFIG.api.reviewsEndpoint;
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    author_name: reviewData.name,
                    content: reviewData.comment,
                    rating: reviewData.rating
                })
            });
            const result = await response.json();
            return result;
        } catch (error) {
            // silently fail
            return { success: false, message: this._t('reviews.errorConnection', 'Bağlantı hatası') };
        }
    },

    /**
     * Render star rating HTML (display only)
     */
    renderStars(rating) {
        let html = '';
        for (let i = 1; i <= 5; i++) {
            html += `<span class="review-star ${i <= rating ? 'filled' : ''}">★</span>`;
        }
        return html;
    },

    /**
     * Render interactive star rating input
     */
    renderStarInput(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;

        container.innerHTML = `
            <div class="star-input" id="star-input">
                ${[1, 2, 3, 4, 5].map(i => `
                    <span class="star-btn" data-rating="${i}" onclick="reviewsComponent.setRating(${i})">★</span>
                `).join('')}
                <input type="hidden" id="review-rating" value="0">
            </div>
        `;
    },

    /**
     * Set rating value
     */
    setRating(rating) {
        document.getElementById('review-rating').value = rating;
        document.querySelectorAll('.star-btn').forEach((star, idx) => {
            star.classList.toggle('active', idx < rating);
        });
    },

    /**
     * Render marquee (scrolling reviews) on homepage
     */
    async renderMarquee(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;

        const reviews = await this.getReviews();
        if (!reviews.length) {
            container.style.display = 'none';
            return;
        }

        const reviewCards = reviews.map(r => `
            <div class="review-marquee-card">
                <div class="review-marquee-stars">${this.renderStars(r.rating)}</div>
                <p class="review-marquee-text">"${this.escapeHtml(r.comment)}"</p>
                <span class="review-marquee-author">— ${this.escapeHtml(r.name)}</span>
            </div>
        `).join('');

        container.innerHTML = `
            <div class="reviews-marquee-wrapper">
                <div class="reviews-marquee-track">
                    ${reviewCards}
                    ${reviewCards}
                </div>
            </div>
        `;

        const track = container.querySelector('.reviews-marquee-track');
        if (track) {
            const duration = Math.max(reviews.length * 8, 20);
            track.style.animationDuration = `${duration}s`;
        }
    },

    /**
     * Render review form (i18n)
     */
    renderForm(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;

        container.innerHTML = `
            <div class="review-form-card">
                <h3 class="review-form-title">
                    <span class="material-symbols-outlined">rate_review</span>
                    ${this._t('reviews.formTitle', 'Yorum Bırakın')}
                </h3>
                <form id="review-submit-form" onsubmit="reviewsComponent.handleSubmit(event)">
                    <div class="review-form-group">
                        <label class="review-form-label">${this._t('reviews.ratingLabel', 'Puanınız *')}</label>
                        <div id="star-rating-input"></div>
                    </div>
                    <div class="review-form-group">
                        <label class="review-form-label" for="review-name">${this._t('reviews.nameLabel', 'Adınız *')}</label>
                        <input type="text" id="review-name" class="review-form-input" 
                            placeholder="${this._t('reviews.namePlaceholder', 'Adınızı yazın')}" required>
                    </div>
                    <div class="review-form-group">
                        <label class="review-form-label" for="review-comment">${this._t('reviews.commentLabel', 'Yorumunuz *')}</label>
                        <textarea id="review-comment" class="review-form-textarea" 
                            placeholder="${this._t('reviews.commentPlaceholder', 'Deneyiminizi paylaşın...')}" rows="3" required></textarea>
                    </div>
                    <button type="submit" class="review-form-btn" id="review-submit-btn">
                        <span class="material-symbols-outlined">send</span>
                        ${this._t('reviews.submitBtn', 'Yorum Gönder')}
                    </button>
                    <div id="review-form-message" class="review-form-message"></div>
                </form>
            </div>
        `;

        this.renderStarInput('star-rating-input');
    },

    /**
     * Render reviews list (max 10, i18n)
     */
    async renderList(containerId, maxCount = 10) {
        const container = document.getElementById(containerId);
        if (!container) return;

        const reviews = await this.getReviews();
        if (!reviews.length) {
            container.innerHTML = `<p class="reviews-empty">${this._t('reviews.emptyText', 'Henüz yorum yapılmamış. İlk yorumu siz bırakın!')}</p>`;
            return;
        }

        container.innerHTML = reviews.slice(0, maxCount).map(r => `
            <div class="review-card">
                <div class="review-card-header">
                    <div class="review-card-avatar">${r.name.charAt(0).toUpperCase()}</div>
                    <div>
                        <span class="review-card-name">${this.escapeHtml(r.name)}</span>
                        <div class="review-card-stars">${this.renderStars(r.rating)}</div>
                    </div>
                    <span class="review-card-date">${this.formatDate(r.date)}</span>
                </div>
                <p class="review-card-text">${this.escapeHtml(r.comment)}</p>
            </div>
        `).join('');
    },

    /**
     * Handle form submission (i18n)
     */
    async handleSubmit(e) {
        e.preventDefault();

        const rating = parseInt(document.getElementById('review-rating')?.value || 0);
        const name = document.getElementById('review-name')?.value.trim();
        const comment = document.getElementById('review-comment')?.value.trim();
        const msgEl = document.getElementById('review-form-message');
        const btn = document.getElementById('review-submit-btn');

        // Validation
        if (!rating || rating < 1) {
            this.showMessage(msgEl, this._t('reviews.errorRating', 'Lütfen bir puan seçin.'), 'error');
            return;
        }
        if (!name || name.length < 2 || name.length > 100) {
            this.showMessage(msgEl, this._t('reviews.errorName', 'Lütfen adınızı girin (2-100 karakter).'), 'error');
            return;
        }
        if (!comment || comment.length < 5) {
            this.showMessage(msgEl, this._t('reviews.errorComment', 'Lütfen en az 5 karakter yorum yazın.'), 'error');
            return;
        }

        // Disable button
        btn.disabled = true;
        btn.innerHTML = `<span class="material-symbols-outlined spinning">sync</span> ${this._t('reviews.submitting', 'Gönderiliyor...')}`;

        const result = await this.submitReview({ name, rating, comment });

        if (result.success) {
            this.showMessage(msgEl, this._t('reviews.successMsg', '✅ Yorumunuz alındı! Onaylandıktan sonra yayınlanacaktır.'), 'success');
            document.getElementById('review-submit-form').reset();
            document.querySelectorAll('.star-btn').forEach(s => s.classList.remove('active'));
            document.getElementById('review-rating').value = 0;
        } else {
            // API Türkçe mesaj döner — i18n çevirisini kullan
            const errorMsg = this._t('reviews.errorSubmit', 'Yorum gönderilemedi.');
            this.showMessage(msgEl, errorMsg, 'error');
        }

        btn.disabled = false;
        btn.innerHTML = `<span class="material-symbols-outlined">send</span> ${this._t('reviews.submitBtn', 'Yorum Gönder')}`;
    },

    /**
     * Show form message
     */
    showMessage(el, message, type) {
        if (!el) return;
        el.textContent = message;
        el.className = `review-form-message ${type}`;
        setTimeout(() => { el.textContent = ''; el.className = 'review-form-message'; }, 5000);
    },

    /**
     * Escape HTML for XSS protection
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    },

    /**
     * Format date (locale-aware)
     */
    formatDate(dateStr) {
        try {
            const locale = (window.i18n && i18n.getLocale) ? i18n.getLocale() : 'tr-TR';
            return new Date(dateStr).toLocaleDateString(locale, {
                day: 'numeric', month: 'short', year: 'numeric'
            });
        } catch {
            return '';
        }
    }
};

window.reviewsComponent = reviewsComponent;
