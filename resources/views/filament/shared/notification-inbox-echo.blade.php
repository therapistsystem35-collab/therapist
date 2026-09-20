{{-- Subscribe authenticated user to private inbox channel (Admin / Physio / Patient). --}}
@auth
    @php
        $inboxUserId = (int) auth()->id();
        $inboxChannel = 'App.Domains.Users.Models.User.'.$inboxUserId;
        $cspNonce = $cspNonce ?? (\Illuminate\Support\Facades\Vite::cspNonce() ?? \Illuminate\Support\Facades\Vite::useCspNonce());
        $inboxDebug = (bool) config('app.debug');
    @endphp
    <script nonce="{{ $cspNonce }}" data-navigate-once>
        (function () {
            var channelName = @js($inboxChannel);
            var debugOn = @js($inboxDebug);
            var subscribed = false;
            var toastHost = null;
            var lastUnreadCount = null;
            var lastToastKey = '';
            var lastToastAt = 0;

            function log() {
                if (!debugOn) return;
                var args = Array.prototype.slice.call(arguments);
                args.unshift('[TheraLink inbox]');
                console.log.apply(console, args);
            }

            function normalize(raw) {
                var payload = raw;
                if (typeof payload === 'string') {
                    try { payload = JSON.parse(payload); } catch (e) { return {}; }
                }
                if (!payload || typeof payload !== 'object') {
                    return {};
                }
                if (typeof payload.data === 'string') {
                    try {
                        var nested = JSON.parse(payload.data);
                        if (nested && typeof nested === 'object') payload = nested;
                    } catch (e) {}
                }
                var card = payload.notification;
                if (card && typeof card === 'object' && !Array.isArray(card) && Object.keys(card).length === 0) {
                    card = null;
                }
                var unread = payload.unread_count ?? payload.unreadCount;
                unread = unread === undefined || unread === null ? null : Number(unread);
                if (unread !== null && Number.isNaN(unread)) unread = null;

                return {
                    reason: payload.reason || null,
                    unread_count: unread,
                    notification: card && typeof card === 'object' && !Array.isArray(card) ? card : null,
                };
            }

            function ensureToastHost() {
                if (toastHost && document.body.contains(toastHost)) {
                    return toastHost;
                }
                toastHost = document.getElementById('tl-inbox-toast-host');
                if (!toastHost) {
                    toastHost = document.createElement('div');
                    toastHost.id = 'tl-inbox-toast-host';
                    toastHost.className = 'tl-inbox-toast-host';
                    toastHost.setAttribute('aria-live', 'polite');
                    document.body.appendChild(toastHost);
                }
                return toastHost;
            }

            /** Working DOM toast — styled like Filament success CRUD flashes. */
            function showClientToast(title, body) {
                var key = String(title) + '|' + String(body || '');
                var now = Date.now();
                if (key === lastToastKey && now - lastToastAt < 2000) {
                    log('toast debounced');
                    return;
                }
                lastToastKey = key;
                lastToastAt = now;

                var host = ensureToastHost();
                var el = document.createElement('div');
                el.className = 'tl-inbox-toast tl-inbox-toast--success';
                el.setAttribute('role', 'status');

                var icon = document.createElement('div');
                icon.className = 'tl-inbox-toast__icon';
                icon.setAttribute('aria-hidden', 'true');
                icon.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>';
                el.appendChild(icon);

                var main = document.createElement('div');
                main.className = 'tl-inbox-toast__main';

                var titleEl = document.createElement('p');
                titleEl.className = 'tl-inbox-toast__title';
                titleEl.textContent = title || 'New notification';
                main.appendChild(titleEl);

                if (body) {
                    var bodyEl = document.createElement('p');
                    bodyEl.className = 'tl-inbox-toast__body';
                    bodyEl.textContent = body;
                    main.appendChild(bodyEl);
                }

                el.appendChild(main);

                var close = document.createElement('button');
                close.type = 'button';
                close.className = 'tl-inbox-toast__close';
                close.setAttribute('aria-label', 'Dismiss');
                close.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>';
                el.appendChild(close);

                host.appendChild(el);
                requestAnimationFrame(function () {
                    el.classList.add('is-shown');
                });

                var remove = function () {
                    el.classList.add('is-leaving');
                    el.classList.remove('is-shown');
                    setTimeout(function () {
                        if (el.parentNode) el.parentNode.removeChild(el);
                    }, 220);
                };

                close.addEventListener('click', remove);
                setTimeout(remove, 8000);
                log('toast shown', { title: title, body: body });
            }

            function handleInboxEvent(raw) {
                var payload = normalize(raw);
                var card = payload.notification;
                var unread = payload.unread_count;

                log('event', {
                    reason: payload.reason,
                    unread_count: unread,
                    lastUnreadCount: lastUnreadCount,
                    title: card && card.title,
                });

                if (unread !== null) {
                    lastUnreadCount = unread;
                }

                // Only toast on created cards — ignore follow-up count events.
                if (payload.reason === 'created' && card && (card.title || card.body || card.id)) {
                    showClientToast(
                        card.title ? String(card.title) : 'New notification',
                        card.body ? String(card.body) : null
                    );
                }

                if (window.Livewire && typeof window.Livewire.dispatch === 'function') {
                    window.Livewire.dispatch('refresh-sidebar');
                    window.Livewire.dispatch('notification-inbox-updated', raw || {});
                }
            }

            function subscribeInbox() {
                if (subscribed || !window.Echo || typeof window.Echo.private !== 'function') {
                    return;
                }
                subscribed = true;
                try {
                    window.Echo.private(channelName)
                        .listen('.notification.inbox.updated', function (event) {
                            handleInboxEvent(event || {});
                        });
                    log('subscribed', channelName);
                } catch (e) {
                    subscribed = false;
                    console.warn('[TheraLink inbox] subscribe failed', e);
                }
            }

            window.__theralinkInbox = {
                toast: showClientToast,
                status: function () {
                    return { channelName: channelName, subscribed: subscribed, lastUnreadCount: lastUnreadCount };
                },
            };

            function boot() {
                subscribeInbox();
                if (!subscribed) {
                    window.addEventListener('EchoLoaded', subscribeInbox, { once: true });
                }
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', boot, { once: true });
            } else {
                boot();
            }
        })();
    </script>
@endauth
