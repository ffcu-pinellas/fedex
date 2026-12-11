/**
 * Global Data Layer (GDL) initialization and tracking for FedEx location chooser
 * Handles page tracking and user interaction events with location/language selection
 */
(function(window, document) {
  'use strict';

  // Configuration
  const CONFIG = {
    SCRIPT_URL: `${window.location.origin}/gdl/next/gdl-next-fedex.js`,
    PLATFORM: { COUNTRY_CODE: 'GC', LANGUAGE_CODE: 'en', PLATFORM_NAME: 'fedex' },
    SCREEN_NAME: 'global/choose-location',
    LINK_LOCATION: 'content',
    SELECTOR: '.column_control.section'
  };

  // Translation mappings: English -> [local variants]
  const TRANSLATIONS = {
    countries: {
      'China': ['中国', '中國'],
      'Japan': ['日本'],
      'South Korea': ['한국', '대한민국'],
      'Germany': ['Deutschland'],
      'Austria': ['Österreich'],
      'Switzerland': ['Schweiz', 'Suisse', 'Svizzera'],
      'Netherlands': ['Nederland'],
      'Spain': ['España'],
      'Mexico': ['México'],
      'Belgium': ['Belgique', 'België'],
      'Italy': ['Italia'],
      'Brazil': ['Brasil'],
      'Poland': ['Polska'],
      'Czech Republic': ['Česká republika', 'Česko'],
      'Hungary': ['Magyarország'],
      'Romania': ['România'],
      'Russia': ['Россия'],
      'Ukraine': ['Україна'],
      'Estonia': ['Eesti'],
      'UAE': ['الإمارات', 'الإمارات العربية المتحدة'],
      'Saudi Arabia': ['السعودية', 'المملكة العربية السعودية'],
      'Turkey': ['Türkiye'],
      'Greece': ['Ελλάδα'],
      'Thailand': ['ไทย'],
      'Vietnam': ['Việt Nam']
    },
    languages: {
      'Chinese': ['简体中文', '繁體中文', '中文'],
      'Simplified Chinese': ['简体'],
      'Traditional Chinese': ['繁体', '繁體'],
      'Japanese': ['日本語'],
      'Korean': ['한국어', '한글'],
      'German': ['Deutsch'],
      'Dutch': ['Nederlands'],
      'Finnish': ['Suomi'],
      'Swedish': ['Svenska'],
      'Norwegian': ['Norsk'],
      'Danish': ['Dansk'],
      'Estonian': ['eesti keel'],
      'Spanish': ['Español'],
      'French': ['Français'],
      'Italian': ['Italiano'],
      'Portuguese': ['Português'],
      'Polish': ['Polski'],
      'Czech': ['Čeština'],
      'Hungarian': ['Magyar'],
      'Romanian': ['Română'],
      'Slovak': ['Slovenčina'],
      'Slovenian': ['Slovenščina'],
      'Bulgarian': ['Български'],
      'Russian': ['Русский'],
      'Ukrainian': ['Українська'],
      'Greek': ['Ελληνικά'],
      'Arabic': ['العربية', 'عربي', 'العَرَبِيَّة'],
      'Turkish': ['Türkçe'],
      'Thai': ['ไทย', 'ภาษาไทย'],
      'Vietnamese': ['Tiếng Việt'],
      'Indonesian': ['Bahasa Indonesia'],
      'Malay': ['Bahasa Melayu'],
      'Hindi': ['हिन्दी'],
      'Hebrew': ['עברית']
    }
  };

  // Initialize namespace
  window.FDX = window.FDX || {};
  window.FDX.GDL = window.FDX.GDL || [];

  // Build reverse lookup maps (local -> English)
  const TRANSLATION_LOOKUP = Object.entries(TRANSLATIONS).reduce((acc, [category, map]) => {
    acc[category] = Object.entries(map).reduce((lookup, [english, locals]) => {
      locals.forEach(local => { lookup[local] = english; });
      return lookup;
    }, {});
    return acc;
  }, {});

  /**
   * Translate local name to English
   * @param {string} name - Name in any language
   * @param {string} category - 'countries' or 'languages'
   * @returns {string} English name or original
   */
  const translateToEnglish = (name, category) => 
    TRANSLATION_LOOKUP[category]?.[name.trim()] || name.trim();

  /**
   * Extract country name from paragraph (removes link text)
   * @param {HTMLElement} paragraph - Paragraph element
   * @returns {string} Country name
   */
  const extractCountryName = (paragraph) => {
    const clone = paragraph.cloneNode(true);
    clone.querySelectorAll('a').forEach(link => link.remove());
    return clone.textContent.trim().split('|')[0].trim();
  };

  /**
   * Push tracking event to GDL
   * @param {string} eventType - Event type
   * @param {Object} data - Tracking data
   */
  const pushEvent = (eventType, data) => 
    window.FDX.GDL.push(['event', [eventType, data]]);

  /**
   * Load GDL script dynamically and execute callback when ready
   * @param {Function} callback - Function to execute after script loads
   */
  const loadGDLScript = (callback) => {
    const script = document.createElement('script');
    script.src = CONFIG.SCRIPT_URL;
    script.async = true;
    script.onload = () => {
      // Wait a tick to ensure GDL is fully initialized
      setTimeout(callback, 0);
    };
    script.onerror = () => {
      console.error('Failed to load GDL script');
    };
    document.head.appendChild(script);
  };

  /**
   * Track page info
   */
  const trackPageInfo = () => pushEvent('page_info', {
    platform: {
      country_code: CONFIG.PLATFORM.COUNTRY_CODE,
      language_code: CONFIG.PLATFORM.LANGUAGE_CODE,
      platform_name: CONFIG.PLATFORM.PLATFORM_NAME
    },
    screen: { screen_name: CONFIG.SCREEN_NAME }
  });

  /**
   * Track link interaction
   * @param {string} country - Country name
   * @param {string} language - Language name
   * @param {string} url - Link URL
   */
  const trackLinkInteraction = (country, language, url) => pushEvent('interaction', {
    link: {
      link_name: `${translateToEnglish(country, 'countries')} - ${translateToEnglish(language, 'languages')}`,
      link_url: url,
      link_location: CONFIG.LINK_LOCATION
    }
  });

  /**
   * Handle location link clicks
   * @param {Event} event - Click event
   */
  const handleLocationLinkClick = (event) => {
    const { target } = event;
    if (target.tagName !== 'A') return;

    const paragraph = target.closest('p');
    if (!paragraph) return;

    trackLinkInteraction(
      extractCountryName(paragraph),
      target.textContent.trim(),
      target.getAttribute('href')
    );
  };

  /**
   * Initialize tracking
   */
  const initialize = () => {
    // Load GDL script first, then track events after it's ready
    loadGDLScript(() => {
      trackPageInfo();
      document.querySelectorAll(CONFIG.SELECTOR).forEach(el => 
        el.addEventListener('click', handleLocationLinkClick)
      );
    });
  };

  // Start on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }

})(window, document);