/**
 * Copyright © 2024 WeCreate, Inc., All Rights Reserved
 * Author: Will Carpenter
 **/
;

(function ($, win, mK) {

    // ===== AEM editor title lock state =====
    if (typeof mK._aemTitleLock === 'undefined') {
        mK._aemTitleLock = {
            originalTitle: document.title,
            isEditMode: false,
            observerAttached: false
        };
    }

    mK.setInitHandler('[data-mavice-kaltura-simple-player-v7]', init_v7);

    /////////////

    function setupTitleLock() {
        mK._aemTitleLock.isEditMode = true;
        
        if (mK._aemTitleLock.observerAttached) return;
        
        var titleEl = document.querySelector('title');
        if (!titleEl) return;
        
        new MutationObserver(function () {
            if (document.title !== mK._aemTitleLock.originalTitle) {
                document.title = mK._aemTitleLock.originalTitle;
            }
        }).observe(titleEl, { childList: true });
        
        mK._aemTitleLock.observerAttached = true;
    }

    function init_v7(components) {

        if (components.length === 0) {
            return;
        }

        components.each(function () {

            var $cnt = $(this);

            var hasData = $cnt.data('mavice-kpinit');

            if (hasData || hasData === 'true') {

                if (typeof mK.playerV7InstanceIds === 'undefined' || mK.playerV7InstanceIds === null) {
                    mK.playerV7InstanceIds = [];
                }

                if (typeof mK.playerV7Instances === 'undefined' || mK.playerV7Instances === null) {
                    mK.playerV7Instances = [];
                }

                var videoId = $cnt.data('mavice-kp-videoid'),
                    partnerId = $cnt.data('mavice-kp-partnerid'),
                    playerId = $cnt.data('mavice-kp-playerid'),
                    playerToken = $cnt.data('mavice-kp-playertoken'),
                    isEditMode = $cnt.data('mavice-kp-iseditmode'),
                    // should never autoplay in edit mode...edit overlay leaves authors no way to stop the video.
                    autoPlay = (isEditMode) ? false : $cnt.data('mavice-kp-autoplay'),
                    thumbnail = $cnt.data('mavice-kp-thumbnail'),
                    aemPageTitle = $cnt.data('mavice-kp-aempagetitle'),
                    // optional: 'none' | 'metadata' | 'auto' - defers fetching the media stream until playback is requested (e.g. hero video)
                    preload = $cnt.data('mavice-kp-preload'),
                    playerInstanceId = $cnt.find('.mavice-kp-player').attr('id'),
                    kpRef = null;

                // ===== Enable title lock in editor mode =====
                if (isEditMode) {
                    setupTitleLock();
                }

                if (playerInstanceId === '' || playerInstanceId === 'mavice-kaltura-vp') {
                    playerInstanceId = 'mavice-kaltura-vp_' + mK.playerV7InstanceIds.length;
                    $cnt.find('.mavice-kp-player').attr('id', playerInstanceId);
                }

                mK.playerV7InstanceIds.push(playerInstanceId);

                // called when player is initialized and sets up listener for play event and subsequent call to pause other players
                function kpReady(playerId) {
                    kpRef = mK.playerV7Instances[playerId];

                    kpRef.addEventListener("play", function (e) {
                        pauseOtherPlayers(playerId);
                    });
                }

                // called when another player begins playback and effectively pauses other players
                function pauseOtherPlayers(currentId) {

                    for (var i = 0; i < mK.playerV7InstanceIds.length; i++) {
                        var pid = mK.playerV7InstanceIds[i];

                        if (pid !== currentId) {
                            var kp = mK.playerV7Instances[pid];

                            if (typeof kp !== 'undefined' && kp !== null) {
                                kp.pause();
                            }
                        }
                    }
                }

                // When authored autoplay is on, defer the whole player setup (and therefore the
                // media manifest/stream fetch + native autoplay) until the component is visible to
                // the user, instead of firing it immediately on page load.
                var shouldDeferForAutoplay = (autoPlay === true || autoPlay === 'true');

                // Basic Config Only
                //
                // NOTE: playback.autoplay keeps the authored value so we rely on Kaltura's own,
                // proven autoplay handling (including its muted-fallback for browser autoplay
                // policies). We do NOT change how the player plays; we only change WHEN the player
                // is initialized: for autoplay videos we delay KalturaPlayer.setup()/loadMedia()
                // until the component scrolls into the viewport (see triggerLoad/observeThenLoad),
                // so the ~2MB stream is not downloaded before the user can see the video. For
                // non-autoplay videos the player is set up immediately as before (poster shown,
                // click-to-play, no eager fetch), preserving existing behavior for all components.
                var kpV7Cfg = {

                    targetId: playerInstanceId,
                    provider: {
                        partnerId: partnerId,
                        uiConfId: playerId
                    }

                    ,
                    playback: {
                        autoplay: autoPlay
                    }
                }

                    ;

                // Only defer preloading when explicitly requested (e.g. hero video), leaving
                // existing player behavior unchanged for all other Kaltura v7 usages.
                if (typeof preload !== 'undefined' && preload !== '' && preload !== null) {
                    kpV7Cfg.playback.preload = preload;
                }

                // Runs v7Load() once the given element enters the viewport. Falls back to loading
                // immediately if the element is missing or IntersectionObserver isn't supported.
                function observeThenLoad(el) {
                    if (!el || typeof IntersectionObserver === 'undefined') {
                        v7Load();
                        return;
                    }

                    var observer = new IntersectionObserver(function (entries) {
                        entries.forEach(function (entry) {
                            if (entry.isIntersecting) {
                                observer.unobserve(el);
                                observer.disconnect();
                                v7Load();
                            }
                        });
                    }, { threshold: 0.25 });

                    observer.observe(el);
                }

                // Initializes the player now for click-to-play (non-autoplay) videos, or defers
                // initialization until the component is visible for autoplay videos.
                function triggerLoad() {
                    if (shouldDeferForAutoplay) {
                        observeThenLoad($cnt.get(0));
                    } else {
                        v7Load();
                    }
                }

                // Define KS if Player Token Exists
                if (typeof playerToken !== 'undefined' && playerToken !== '' && playerToken !== null) {
                    kpV7Cfg.provider.ks = playerToken;
                }

                // Define Thumbnail if Thumbnail Url Exists
                if (typeof thumbnail !== 'undefined' && thumbnail !== '' && thumbnail !== null) {

                    // setting failover image if given image cannot be loaded

                    var failOverImg = new Image();
                    failOverImg.src = thumbnail;

                    failOverImg.addEventListener('load', function () {
                        // embed with given thumbnail
                        kpV7Cfg.sources = {
                            poster: thumbnail
                        };
                        triggerLoad();
                    });

                    failOverImg.addEventListener('error', function () {
                        // embed with placeholder thumbnail
                        thumbnail = '/content/dam/fedex-com/images/default-image/image-placeholder.jpg';

                        kpV7Cfg.sources = {
                            poster: thumbnail
                        };
                        triggerLoad();
                    });
                } else {
                    triggerLoad();
                }

                // Initialize Player, Add Event Listener(s) and Load Video
                function v7Load() {
                    try {
                        var kpV7 = KalturaPlayer.setup(kpV7Cfg);

                        // Add event listener for ready?
                        kpV7.ready().then(() => {
                            const langName = document.querySelector('#supportedLocales').getAttribute('value');
                            // reset the translations labels for dropdown based on the required languages
                            const allowedLanguages = [...langName.split(",")];
                            kpV7._localPlayer._tracks = kpV7._localPlayer._tracks.filter(item => {
                                return (
                                    item._language === "" || allowedLanguages.includes(item._language, item._active = false) || item._language === "off"
                                );
                            });

                            kpV7._localPlayer._sources.captions = kpV7._localPlayer._sources.captions.filter(item => {
                                return allowedLanguages.includes(item.language);
                            });

                            // Based on the country URL, retrieve and display the corresponding language for video subtitles in Kaltura
                            const currentPath = FDX.DATALAYER.page.pageInfo.locale;
                            const lang = currentPath.split('_')[0];
                            let textTracks = kpV7.getTracks(kpV7.Track.TEXT);
                            let track = textTracks.find(track => track.language === lang);
                            if (track) {
                                kpV7.selectTrack(track);
                            }

                            mK.playerV7Instances[playerInstanceId] = kpV7;
                            kpReady(playerInstanceId);
                        });

                        kpV7.loadMedia({
                            entryId: videoId
                        });
                    }
                    catch (e) {
                        console.error(e.message);
                    }
                }
            }
        });
    }

    function handleScroll() {
        const scrollY = document.documentElement.scrollTop || window.scrollY;
        const viewportHeight = window.innerHeight;
        const documentHeight = document.documentElement.scrollHeight;
        const isNotNearBottom = scrollY + viewportHeight < documentHeight - 10;

        if (isNotNearBottom) {
            sessionStorage.setItem('scrollY', scrollY);
        }
    }

    function restoreScrollListener() {
        window.removeEventListener('scroll', handleScroll);
        window.addEventListener('scroll', handleScroll);
        handleScroll(); // Run once initially
    }

    // Initial attach
    restoreScrollListener();

    // Detect fullscreen toggle
    document.addEventListener('fullscreenchange', () => {
        const isFullscreen = !!document.fullscreenElement;

        if (!isFullscreen) {
            window.scrollBy(0, sessionStorage.getItem('scrollY'));
            restoreScrollListener(); // Reattach scroll handling
        }
    });

})(jQuery, window, mavice.kaltura);