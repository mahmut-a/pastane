/**
 * Footer Component
 */

const footerComponent = {
  /**
   * Render footer HTML
   */
  async render(containerId = 'footer-container') {
    const container = document.getElementById(containerId);
    if (!container) return;

    const info = await dataService.getInfo();
    if (!info) return;

    const currentYear = new Date().getFullYear();
    const lang = i18n.getLang();

    container.innerHTML = `
      <footer class="footer" role="contentinfo">
        <div class="container">
          <div class="footer-grid">
            <!-- Brand -->
            <div class="footer-brand">
              <a href="${router.getUrl('index')}" class="footer-logo">
                <img src="./img/logo.svg" alt="${info.company.name}" class="footer-logo-img" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                <span class="footer-logo-text">${info.company.name.split(' ').slice(0, 2).join(' ')}</span>
                <div class="footer-logo-fallback" style="display: none;">
                  <div class="footer-logo-icon">
                    <span class="material-symbols-outlined" aria-hidden="true">bakery_dining</span>
                  </div>
                  <span class="footer-logo-text">${info.company.name.split(' ').slice(0, 2).join(' ')}</span>
                </div>
              </a>
              <p class="footer-description">${i18n.localize(info.company.description)}</p>
              <div class="footer-social" aria-label="${i18n.t('accessibility.socialMedia')}">
                <a href="${info.social.instagram}" 
                   class="footer-social-link" 
                   target="_blank" 
                   rel="noopener noreferrer"
                   aria-label="Instagram">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                  </svg>
                </a>
                <a href="${info.social.facebook}" 
                   class="footer-social-link" 
                   target="_blank" 
                   rel="noopener noreferrer"
                   aria-label="Facebook">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                  </svg>
                </a>
              </div>
            </div>
            
            <!-- Quick Links -->
            <div>
              <h4 class="footer-title" data-i18n="footer.quickLinks">${i18n.t('footer.quickLinks')}</h4>
              <div class="footer-links">
                <a href="${router.getUrl('index')}" class="footer-link" data-i18n="nav.home">${i18n.t('nav.home')}</a>
                <a href="${router.getUrl('products')}" class="footer-link" data-i18n="nav.products">${i18n.t('nav.products')}</a>
                <a href="${router.getUrl('about')}" class="footer-link" data-i18n="nav.about">${i18n.t('nav.about')}</a>
                <a href="${router.getUrl('references')}" class="footer-link" data-i18n="nav.references">${i18n.t('nav.references')}</a>
                <a href="${router.getUrl('contact')}" class="footer-link" data-i18n="nav.contact">${i18n.t('nav.contact')}</a>
              </div>
            </div>
            
            <!-- Contact -->
            <div>
              <h4 class="footer-title" data-i18n="footer.contactInfo">${i18n.t('footer.contactInfo')}</h4>
              <div class="footer-contact">
                <div class="footer-contact-item">
                  <span class="material-symbols-outlined footer-contact-icon" aria-hidden="true">location_on</span>
                  <a href="${info.contact.googleMapsUrl}" target="_blank" rel="noopener noreferrer" class="footer-contact-text footer-contact-link">
                    ${info.contact.address.street}<br>
                    ${info.contact.address.district} / ${info.contact.address.city}
                  </a>
                </div>
                <div class="footer-contact-item">
                  <span class="material-symbols-outlined footer-contact-icon" aria-hidden="true">call</span>
                  <a href="tel:${info.contact.phone.replace(/\s/g, '')}" class="footer-contact-text">
                    ${info.contact.phone}
                  </a>
                </div>
                <div class="footer-contact-item">
                  <span class="material-symbols-outlined footer-contact-icon" aria-hidden="true">mail</span>
                  <a href="mailto:${info.contact.email}" class="footer-contact-text">
                    ${info.contact.email}
                  </a>
                </div>
              </div>
            </div>
            
            <!-- Working Hours -->
            <div>
              <h4 class="footer-title" data-i18n="contact.workingHours">${i18n.t('contact.workingHours')}</h4>
              <div class="footer-hours">
                ${info.workingHours.isAlwaysOpen ? `
                  <div class="footer-hours-row footer-hours-always-open">
                    <span class="material-symbols-outlined" aria-hidden="true">schedule</span>
                    <span class="footer-hours-text">${i18n.localize(info.workingHours.alwaysOpenText)}</span>
                  </div>
                ` : info.workingHours.schedule.map(slot => `
                  <div class="footer-hours-row">
                    <span class="footer-hours-day">${i18n.localize(slot.days)}</span>
                    <span class="footer-hours-time">${slot.openTime} - ${slot.closeTime}</span>
                  </div>
                `).join('')}
              </div>
            </div>
          </div>
          
          <!-- Bottom -->
          <div class="footer-bottom">
            <p class="footer-copyright">${i18n.t('footer.copyright', { year: currentYear })}</p>
            <div class="footer-legal">
              <a href="${router.getUrl('privacy')}" class="footer-legal-link" data-i18n="footer.privacyPolicy">${i18n.t('footer.privacyPolicy')}</a>
              <a href="${router.getUrl('terms')}" class="footer-legal-link" data-i18n="footer.termsOfUse">${i18n.t('footer.termsOfUse')}</a>
            </div>
          </div>
        </div>
      </footer>
    `;
  }
};

// Export for use in other modules
window.footerComponent = footerComponent;
