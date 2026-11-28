/**
 * Analytics Add-on for Ask Mirror Talk Widget v6.1.0
 * 
 * Adds citation click tracking and feedback without changing existing widget code.
 * Captures qa_log_id from:
 *   1. SSE streaming (via window._amtLastQALogId set by the main widget)
 *   2. Non-streaming fetch (intercepted JSON response)
 *   3. WordPress AJAX wrapper responses
 */

(function() {
    'use strict';
    
    const API_BASE_URL = 'https://ask-mirror-talk-production.up.railway.app';
    const ANALYTICS_CONSENT_KEY = 'amt_analytics_consent_v1';
    let currentQALogId = null;
    let analyticsInitialized = false;
    let productEventTrackingEnabled = true;
    let productEventEndpointMissing = false;
    const recentProductEventSignatures = new Map();
    const POST_ANSWER_EVENTS = new Set([
        'citation_action_used',
        'citation_click_recorded',
        'continuation_action_used',
        'low_match_action',
        'reflection_note_opened',
        'reflection_note_saved',
        'share_cta_used',
        'share_panel_shown',
        'trust_capsule_opened'
    ]);
    const PRODUCT_EVENT_SANITY = {
        enabled: true,
        defaultSampleRate: 1,
        defaultDedupeWindowMs: 0,
        // Keep launch analytics clean for high-frequency UI taps.
        policies: {
            trust_capsule_opened: {
                sampleRate: 1,
                dedupeWindowMs: 120000,
                dedupeFields: ['fallback_mode', 'support_level']
            },
            referral_cta_shown: {
                sampleRate: 1,
                dedupeWindowMs: 180000,
                dedupeFields: ['context', 'theme']
            },
            referral_cta_used: {
                sampleRate: 1,
                dedupeWindowMs: 0,
                dedupeFields: ['context', 'guardrail']
            },
            referral_cta_dismissed: {
                sampleRate: 1,
                dedupeWindowMs: 60000,
                dedupeFields: ['context']
            }
        }
    };
    
    // Store original fetch at module scope so trackCitationClick and submitFeedback can use it
    const originalFetch = window.fetch.bind(window);
    
    // Wait for DOM to be ready
    function init() {
        const consentControl = document.getElementById('amt-analytics-consent');
        const storedConsent = getStoredAnalyticsConsent();

        if (consentControl) {
            consentControl.checked = storedConsent === 'granted';
            consentControl.addEventListener('change', function() {
                const nextConsent = this.checked ? 'granted' : 'denied';
                storeAnalyticsConsent(nextConsent);
                window.dispatchEvent(new CustomEvent('mt:analytics-consent', { detail: { status: nextConsent } }));
                if (nextConsent === 'granted') {
                    initializeAnalytics();
                } else {
                    productEventTrackingEnabled = false;
                    currentQALogId = null;
                }
            });
        }

        if (storedConsent === 'granted') {
            initializeAnalytics();
        }
    }

    function getStoredAnalyticsConsent() {
        try {
            return localStorage.getItem(ANALYTICS_CONSENT_KEY) || 'unset';
        } catch (e) {
            return 'unset';
        }
    }

    function storeAnalyticsConsent(value) {
        try {
            localStorage.setItem(ANALYTICS_CONSENT_KEY, value);
        } catch (e) {
            // Storage can be unavailable in hardened or private browsing modes.
        }
    }

    function initializeAnalytics() {
        if (analyticsInitialized) return;
        analyticsInitialized = true;
        productEventTrackingEnabled = true;

        console.log('✅ Ask Mirror Talk optional analytics enabled');
        
        // Intercept fetch calls to capture qa_log_id from non-streaming responses
        interceptFetch();
        
        // Watch for qa_log_id from SSE streaming (set on window by main widget)
        watchForStreamingQALogId();
        
        // Watch for citation links being added to the DOM
        observeDOM();

        // Track lightweight product events emitted by the main widget
        watchProductEvents();

        // Establish the DAU denominator. This is emitted by the analytics
        // layer itself because the main widget loads before this listener.
        trackProductEvent('app_opened', {
            device_id: getOrCreateAnalyticsDeviceId(),
            entry_surface: window.matchMedia('(display-mode: standalone)').matches ? 'pwa' : 'web',
            local_date: new Date().toLocaleDateString('en-CA')
        });
    }

    function getOrCreateAnalyticsDeviceId() {
        const storageKey = 'amt_device_id';
        try {
            const existing = localStorage.getItem(storageKey);
            if (existing && existing.length >= 16) return existing;
            const generated = ([1e7]+-1e3+-4e3+-8e3+-1e11).replace(/[018]/g, c =>
                (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16)
            );
            localStorage.setItem(storageKey, generated);
            return generated;
        } catch (e) {
            return null;
        }
    }
    
    /**
     * Poll for window._amtLastQALogId which is set by the main widget
     * after an SSE streaming answer completes (the "done" event).
     * This is the PRIMARY path — SSE is the default answer flow.
     */
    function watchForStreamingQALogId() {
        let lastSeen = null;
        
        // Use a MutationObserver on the output element to detect when streaming ends
        // (citations appear after the answer is done streaming)
        const checkGlobal = () => {
            const globalId = window._amtLastQALogId;
            if (globalId && globalId !== lastSeen) {
                lastSeen = globalId;
                currentQALogId = globalId;
                console.log('✅ QA Session ID captured from SSE stream:', currentQALogId);
                
                // Citations are rendered by the main widget; add tracking after a short delay
                setTimeout(() => {
                    addCitationTracking();
                    addFeedbackButtons();
                }, 500);
            }
        };
        
        // Poll every 500ms — lightweight and reliable
        setInterval(checkGlobal, 500);
    }
    
    // Store the qa_log_id when a non-streaming question is answered
    function interceptFetch() {
        window.fetch = function(...args) {
            return originalFetch(...args).then(response => {
                const url = typeof args[0] === 'string' ? args[0] : (args[0]?.url || '');
                
                // Only intercept non-streaming /ask or WordPress AJAX calls (not /ask/stream)
                const isNonStreamingAsk = (url.includes('/ask') && !url.includes('/ask/stream')) || 
                    (url.includes('admin-ajax.php') && args[1]?.body && 
                     typeof args[1].body === 'string' && args[1].body.includes('ask_mirror_talk'));
                
                if (isNonStreamingAsk) {
                    // Clone so the original consumer isn't affected
                    const clonedResponse = response.clone();
                    clonedResponse.json().then(data => {
                        // Handle WordPress AJAX wrapper: {success: true, data: {qa_log_id: ...}}
                        const qaData = data.data || data;
                        if (qaData.qa_log_id) {
                            currentQALogId = qaData.qa_log_id;
                            console.log('✅ QA Session ID captured from fetch:', currentQALogId);
                            
                            setTimeout(() => {
                                addCitationTracking();
                                addFeedbackButtons();
                            }, 1000);
                        }
                    }).catch(() => {
                        // Response wasn't JSON (e.g. streaming) — ignore silently
                    });
                }
                
                return response;
            });
        };
    }
    
    // Observe DOM changes to detect when citations are rendered
    function observeDOM() {
        let debounceTimer = null;
        let isProcessing = false;
        const observer = new MutationObserver((mutations) => {
            // Skip mutations triggered by our own DOM changes
            if (isProcessing) return;
            
            const hasCitations = mutations.some(mutation =>
                Array.from(mutation.addedNodes).some(node =>
                    node.nodeType === 1 && (
                        (node.classList && (
                            node.classList.contains('citation-link') ||
                            node.classList.contains('citation-item')
                        )) ||
                        (node.querySelector && node.querySelector('.citation-link'))
                    )
                )
            );
            
            if (hasCitations && currentQALogId) {
                // Debounce: wait for all citations to be added before processing
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    isProcessing = true;
                    addCitationTracking();
                    addFeedbackButtons();
                    isProcessing = false;
                }, 300);
            }
        });
        
        // Start observing
        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    function watchProductEvents() {
        window.addEventListener('amt:product-event', function(event) {
            const detail = event.detail || {};
            const eventName = detail.eventName;
            if (!eventName) return;
            trackProductEvent(eventName, detail.metadata || {});
        });
    }

    function getEventPolicy(eventName) {
        if (!PRODUCT_EVENT_SANITY.enabled) return null;
        const specific = PRODUCT_EVENT_SANITY.policies[eventName] || {};
        return {
            sampleRate: typeof specific.sampleRate === 'number' ? specific.sampleRate : PRODUCT_EVENT_SANITY.defaultSampleRate,
            dedupeWindowMs: typeof specific.dedupeWindowMs === 'number' ? specific.dedupeWindowMs : PRODUCT_EVENT_SANITY.defaultDedupeWindowMs,
            dedupeFields: Array.isArray(specific.dedupeFields) ? specific.dedupeFields : []
        };
    }

    function buildEventSignature(eventName, metadata, dedupeFields) {
        const fields = Array.isArray(dedupeFields) ? dedupeFields : [];
        if (!fields.length) return '';
        const parts = fields.map((field) => {
            const value = metadata && Object.prototype.hasOwnProperty.call(metadata, field) ? metadata[field] : '';
            return `${field}:${String(value || '')}`;
        });
        return `${eventName}|${parts.join('|')}`;
    }

    function pruneRecentEventSignatures(nowMs) {
        const horizon = nowMs - 15 * 60 * 1000;
        for (const [signature, ts] of recentProductEventSignatures.entries()) {
            if (ts < horizon) {
                recentProductEventSignatures.delete(signature);
            }
        }
    }

    function shouldTrackProductEvent(eventName, metadata) {
        const policy = getEventPolicy(eventName);
        if (!policy) return true;

        const sampleRate = Math.max(0, Math.min(1, policy.sampleRate));
        if (sampleRate < 1 && Math.random() > sampleRate) {
            return false;
        }

        if (!policy.dedupeWindowMs) {
            return true;
        }

        const nowMs = Date.now();
        pruneRecentEventSignatures(nowMs);
        const signature = buildEventSignature(eventName, metadata, policy.dedupeFields);
        if (!signature) {
            return true;
        }

        const lastSeenMs = recentProductEventSignatures.get(signature) || 0;
        if (lastSeenMs && nowMs - lastSeenMs < policy.dedupeWindowMs) {
            return false;
        }

        recentProductEventSignatures.set(signature, nowMs);
        return true;
    }
    
    /**
     * Add click tracking to all citation links
     */
    function addCitationTracking() {
        // Find all citation links - they have data-episode-id attribute
        const citationLinks = document.querySelectorAll('a[data-episode-id]:not([data-tracking-enabled]), .citation-link:not([data-tracking-enabled])');
        
        if (citationLinks.length === 0) return;
        
        citationLinks.forEach(link => {
            link.setAttribute('data-tracking-enabled', 'true');
            
            link.addEventListener('click', function(e) {
                // Get episode_id and timestamp from data attributes
                const episodeId = this.dataset.episodeId;
                const timestamp = this.dataset.timestamp || null;
                
                if (episodeId && currentQALogId) {
                    trackCitationClick(episodeId, timestamp);
                }
            });
        });
        
        console.log(`✅ Citation tracking added to ${citationLinks.length} links`);
    }
    
    /**
     * Track a citation click
     */
    async function trackCitationClick(episodeId, timestamp = null) {
        if (!currentQALogId) {
            console.warn('⚠️ No QA log ID available for tracking');
            return;
        }
        
        try {
            const payload = {
                qa_log_id: currentQALogId,
                episode_id: parseInt(episodeId)
            };
            
            if (timestamp !== null) {
                payload.timestamp = parseFloat(timestamp);
            }
            
            await originalFetch(`${API_BASE_URL}/api/citation/click`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });

            trackProductEvent('citation_click_recorded', {
                episode_id: parseInt(episodeId),
                timestamp: timestamp !== null ? parseFloat(timestamp) : null
            });
            
            console.log('✅ Citation click tracked:', { episodeId, timestamp });
            
        } catch (error) {
            console.error('❌ Citation tracking failed:', error);
        }
    }

    async function trackProductEvent(eventName, metadata = {}) {
        if (!productEventTrackingEnabled) {
            return;
        }

        if (!shouldTrackProductEvent(eventName, metadata)) {
            return;
        }

        try {
            const params = new URLSearchParams(window.location.search);
            const explicitQALogIdRaw = metadata && Object.prototype.hasOwnProperty.call(metadata, 'qa_log_id')
                ? metadata.qa_log_id
                : null;
            const explicitQALogId = Number(explicitQALogIdRaw);
            const mayInheritCurrentQALogId = POST_ANSWER_EVENTS.has(eventName);
            const qaLogIdForEvent = Number.isFinite(explicitQALogId) && explicitQALogId > 0
                ? explicitQALogId
                : (mayInheritCurrentQALogId ? currentQALogId : null);

            // Keep rolling context in sync when a strongly linked completion event arrives.
            if (eventName === 'question_answered' && qaLogIdForEvent) {
                currentQALogId = qaLogIdForEvent;
            }

            const metadataPayload = Object.assign({}, metadata);
            if (Object.prototype.hasOwnProperty.call(metadataPayload, 'qa_log_id')) {
                delete metadataPayload.qa_log_id;
            }

            const response = await originalFetch(`${API_BASE_URL}/api/client-event`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    qa_log_id: qaLogIdForEvent,
                    event_name: eventName,
                    metadata: Object.assign({
                        page_path: window.location.pathname,
                        page_url: window.location.href,
                        referrer: document.referrer || null,
                        utm_source: params.get('utm_source') || null,
                        utm_medium: params.get('utm_medium') || null,
                        utm_campaign: params.get('utm_campaign') || null,
                        utm_content: params.get('utm_content') || null,
                        referral_code: params.get('ref') || null,
                    }, metadataPayload)
                })
            });

            if (response.status === 404) {
                productEventTrackingEnabled = false;
                if (!productEventEndpointMissing) {
                    productEventEndpointMissing = true;
                    console.info('ℹ️ Product event endpoint is not live yet; disabling client-event tracking for this page load');
                }
                return;
            }

            if (!response.ok) {
                throw new Error(`client-event returned ${response.status}`);
            }

            console.log('✅ Product event tracked:', { eventName, metadata, qaLogId: qaLogIdForEvent });
        } catch (error) {
            console.error('❌ Product event tracking failed:', error);
        }
    }
    
    /**
     * Add feedback buttons to the answer container
     */
    function addFeedbackButtons() {
        // Find the citations container - feedback goes after citations
        const citationsContainer = document.querySelector('.ask-mirror-talk-citations');
        if (!citationsContainer) {
            console.warn('⚠️ Citations container not found for feedback buttons');
            console.warn('Available containers:', {
                askMirrorTalk: document.querySelector('.ask-mirror-talk'),
                citations: document.querySelector('#ask-mirror-talk-citations'),
                response: document.querySelector('.ask-mirror-talk-response')
            });
            return;
        }
        
        // Check if feedback section already exists
        if (document.getElementById('amt-feedback-section')) {
            return;
        }
        
        // Create feedback section — two-step: initial thumbs, then negative detail
        const feedbackHTML = `
            <div id="amt-feedback-section" class="amt-feedback-section">
                <div class="amt-feedback-step amt-feedback-step-initial">
                    <span class="amt-feedback-question">Was this answer helpful?</span>
                    <div class="amt-feedback-buttons">
                        <button class="amt-feedback-btn amt-feedback-positive" data-type="positive">
                            👍 Yes, helpful
                        </button>
                        <button class="amt-feedback-btn amt-feedback-negative" data-type="negative">
                            👎 Not quite
                        </button>
                    </div>
                </div>

                <div class="amt-feedback-step amt-feedback-step-detail" style="display:none;">
                    <p class="amt-feedback-question" style="margin-bottom:8px;">What went wrong?</p>
                    <div class="amt-feedback-chips">
                        <button class="amt-chip" data-reason="Too vague">Too vague</button>
                        <button class="amt-chip" data-reason="Wrong topic">Wrong topic</button>
                        <button class="amt-chip" data-reason="Needs more depth">Needs more depth</button>
                        <button class="amt-chip" data-reason="Other">Other</button>
                    </div>
                    <textarea class="amt-feedback-comment" placeholder="Anything else? (optional)" rows="2" maxlength="500"></textarea>
                    <div style="margin-top:6px;">
                        <button class="amt-feedback-submit">Submit feedback</button>
                        <button class="amt-feedback-skip">Skip</button>
                    </div>
                </div>

                <div class="amt-feedback-thanks" style="display:none;"></div>
            </div>
        `;
        
        citationsContainer.insertAdjacentHTML('beforeend', feedbackHTML);
        
        const section = document.getElementById('amt-feedback-section');
        let selectedReason = null;
        
        // ── Thumbs handlers ──────────────────────────────────────────────
        section.querySelector('.amt-feedback-positive').addEventListener('click', function() {
            submitFeedback('positive', null, null);
        });
        
        section.querySelector('.amt-feedback-negative').addEventListener('click', function() {
            section.querySelector('.amt-feedback-step-initial').style.display = 'none';
            section.querySelector('.amt-feedback-step-detail').style.display = 'block';
        });
        
        // ── Chip selection ───────────────────────────────────────────────
        section.querySelectorAll('.amt-chip').forEach(chip => {
            chip.addEventListener('click', function() {
                section.querySelectorAll('.amt-chip').forEach(c => c.classList.remove('amt-chip-selected'));
                this.classList.add('amt-chip-selected');
                selectedReason = this.dataset.reason;
            });
        });
        
        // ── Submit / Skip ────────────────────────────────────────────────
        section.querySelector('.amt-feedback-submit').addEventListener('click', function() {
            const comment = [
                selectedReason,
                section.querySelector('.amt-feedback-comment').value.trim()
            ].filter(Boolean).join(' — ') || null;
            submitFeedback('negative', 1, comment);
        });
        
        section.querySelector('.amt-feedback-skip').addEventListener('click', function() {
            submitFeedback('negative', 1, null);
        });
        
        console.log('✅ Feedback buttons added');
    }
    
    /**
     * Submit user feedback
     */
    async function submitFeedback(feedbackType, rating, comment) {
        const section = document.getElementById('amt-feedback-section');

        // Hide all steps, show thanks immediately for perceived speed
        if (section) {
            section.querySelectorAll('.amt-feedback-step').forEach(s => s.style.display = 'none');
            const thanks = section.querySelector('.amt-feedback-thanks');
            if (thanks) {
                thanks.style.display = 'block';
                thanks.textContent = feedbackType === 'positive'
                    ? '✅ Glad it helped!'
                    : '✅ Thanks — your feedback helps us improve.';
            }
        }

        if (!currentQALogId) {
            console.warn('⚠️ No QA log ID available for feedback');
            return;
        }
        
        try {
            const payload = {
                qa_log_id: currentQALogId,
                feedback_type: feedbackType,
                rating: rating !== null ? rating : (feedbackType === 'positive' ? 5 : 1),
            };
            if (comment) payload.comment = comment;

            await originalFetch(`${API_BASE_URL}/api/feedback`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });

            trackProductEvent('feedback_submitted', {
                feedback_type: feedbackType,
                rating: payload.rating,
                has_comment: !!comment
            });
            
            console.log('✅ Feedback submitted:', feedbackType, comment ? `(${comment})` : '');
            
        } catch (error) {
            console.error('❌ Feedback submission failed:', error);
        }
    }
    
    /**
     * Extract episode ID from citation element
     */
    function extractEpisodeIdFromText(element) {
        // Try to find episode_id from nearby elements or data attributes
        const citationCard = element.closest('[data-episode-id]');
        if (citationCard) {
            return citationCard.dataset.episodeId;
        }
        
        // Look for episode ID in sibling elements
        const container = element.closest('.citation-item, .episode-item');
        if (container) {
            const idElement = container.querySelector('[data-episode-id]');
            if (idElement) return idElement.dataset.episodeId;
        }
        
        return null;
    }
    
    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
    
})();
