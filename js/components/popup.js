/**
 * Popup Component - For references and product details
 */

const popupComponent = {
    currentPopup: null,
    focusTrapCleanup: null,
    previousFocus: null,

    /**
     * Open a popup with reference data
     */
    async openReference(referenceId) {
        const reference = await dataService.getReference(referenceId);
        if (!reference) return;

        const categories = await dataService.getReferenceCategories();
        const category = categories.find(c => c.id === reference.category);

        this.open({
            type: 'reference',
            image: reference.image,
            title: i18n.localize(reference.title),
            meta: [
                { label: i18n.t('popup.client'), value: reference.client },
                { label: i18n.t('popup.date'), value: i18n.formatDate(reference.date) },
                { label: i18n.t('popup.category'), value: category ? i18n.localize(category.name) : '' }
            ],
            description: i18n.localize(reference.description)
        });
    },

    /**
     * Open a popup with custom content
     */
    open(options) {
        // Save current focus
        this.previousFocus = document.activeElement;

        // Prevent body scroll
        document.body.style.overflow = 'hidden';

        // Create popup overlay
        const overlay = document.createElement('div');
        overlay.className = 'popup-overlay';
        overlay.id = 'popup-overlay';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'popup-title');

        // Build meta HTML
        let metaHtml = '';
        if (options.meta && options.meta.length > 0) {
            metaHtml = `
        <div class="popup-meta">
          ${options.meta.map(item => `
            <div class="popup-meta-item">
              <span class="popup-meta-label">${item.label}:</span>
              <span>${item.value}</span>
            </div>
          `).join('')}
        </div>
      `;
        }

        overlay.innerHTML = `
      <div class="popup" role="document">
        <button class="popup-close" aria-label="${i18n.t('popup.close')}">
          <span class="material-symbols-outlined" aria-hidden="true">close</span>
        </button>
        
        ${options.image ? `
          <img src="${options.image}" alt="${options.title}" class="popup-image" loading="lazy">
        ` : ''}
        
        <div class="popup-content">
          <h2 class="popup-title" id="popup-title">${options.title}</h2>
          ${metaHtml}
          ${options.description ? `
            <p class="popup-description">${options.description}</p>
          ` : ''}
          ${options.customContent || ''}
        </div>
      </div>
    `;

        document.body.appendChild(overlay);
        this.currentPopup = overlay;

        // Animate in
        requestAnimationFrame(() => {
            overlay.classList.add('open');
        });

        // Setup events
        this.setupEvents(overlay);

        // Focus trap
        const popup = overlay.querySelector('.popup');
        this.focusTrapCleanup = utils.trapFocus(popup);
    },

    /**
     * Setup popup events
     */
    setupEvents(overlay) {
        const closeBtn = overlay.querySelector('.popup-close');

        // Close button click
        closeBtn?.addEventListener('click', () => this.close());

        // Backdrop click
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) {
                this.close();
            }
        });

        // ESC key
        this.escHandler = (e) => {
            if (e.key === 'Escape') {
                this.close();
            }
        };
        document.addEventListener('keydown', this.escHandler);
    },

    /**
     * Close the popup
     */
    close() {
        if (!this.currentPopup) return;

        const overlay = this.currentPopup;

        // Animate out
        overlay.classList.remove('open');

        // Cleanup
        setTimeout(() => {
            overlay.remove();
            this.currentPopup = null;

            // Restore body scroll
            document.body.style.overflow = '';

            // Cleanup focus trap
            if (this.focusTrapCleanup) {
                this.focusTrapCleanup();
                this.focusTrapCleanup = null;
            }

            // Remove ESC handler
            document.removeEventListener('keydown', this.escHandler);

            // Restore focus
            if (this.previousFocus) {
                this.previousFocus.focus();
                this.previousFocus = null;
            }
        }, 300);
    },

    /**
     * Check if popup is open
     */
    isOpen() {
        return this.currentPopup !== null;
    }
};

// Export for use in other modules
window.popupComponent = popupComponent;
