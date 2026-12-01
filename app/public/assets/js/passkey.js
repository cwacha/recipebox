/**
 * WebAuthn ceremonies for signing in, setting up a first passkey, and registering/removing passkeys.
 * Plain browser JavaScript, no build step. The server owns all verification; this file only converts
 * between JSON/base64url and the ArrayBuffer API.
 */
(function () {
    'use strict';

    const R = window.Recipes;
    const token = document.querySelector('meta[name="csrf-token"]');
    const formToken = document.querySelector('input[name="_csrf"]');
    const csrf = token ? token.getAttribute('content') : (formToken ? formToken.value : '');
    const base = (window.APP && window.APP.base) || '';
    const labels = {working: '', failed: '', passwordWrong: ''};
    const DISMISS_PREFIX = 'recipebox.passkeySetupDismissed.';

    function dismissalKey(account) {
        return DISMISS_PREFIX + String(account || '').trim().toLowerCase();
    }

    function isDismissed(account) {
        try {
            return window.localStorage.getItem(dismissalKey(account)) !== null;
        } catch (ignored) {
            return false;
        }
    }

    function dismiss(account) {
        try {
            window.localStorage.setItem(dismissalKey(account), '1');
        } catch (ignored) {
            // private mode or storage disabled: the prompt may come back next time
        }
    }

    function allowAgain(account) {
        try {
            window.localStorage.removeItem(dismissalKey(account));
        } catch (ignored) {
            // nothing to clean up
        }
    }

    function b64urlToBuffer(value) {
        const base64 = String(value).replace(/-/g, '+').replace(/_/g, '/');
        const padded = base64 + '='.repeat((4 - base64.length % 4) % 4);
        const binary = window.atob(padded);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i++) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes.buffer;
    }

    function bufferToB64url(buffer) {
        const bytes = new Uint8Array(buffer);
        let binary = '';
        for (let i = 0; i < bytes.length; i++) {
            binary += String.fromCharCode(bytes[i]);
        }

        return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }

    async function post(url, data) {
        // Every URL comes from a data-* attribute rendered with $url(), so it already includes APP.base.
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(data)
        });

        let body = null;
        try {
            body = await response.json();
        } catch (ignored) {
            // the status code and the fallback message below are enough
        }

        if (!response.ok) {
            const error = new Error((body && body.error) || R.t('common.request_failed', {status: response.status}));
            error.failure = body;
            throw error;
        }

        return body;
    }

    function supported() {
        return !!(window.PublicKeyCredential && window.isSecureContext && navigator.credentials);
    }

    async function platformSupported() {
        if (!supported()) {
            return false;
        }

        try {
            return await window.PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
        } catch (ignored) {
            return false;
        }
    }

    function message(error) {
        if (error && error.name === 'NotAllowedError') {
            return R.t('common.cancelled');
        }
        if (error && error.message) {
            return error.message;
        }

        return labels.failed || '';
    }

    function optionsForCeremony(options, mode) {
        const publicKey = options.publicKey || options;
        publicKey.challenge = b64urlToBuffer(publicKey.challenge);

        if (mode === 'create' && publicKey.user && publicKey.user.id) {
            publicKey.user.id = b64urlToBuffer(publicKey.user.id);
        }
        ['allowCredentials', 'excludeCredentials'].forEach(function (name) {
            if (Array.isArray(publicKey[name])) {
                publicKey[name] = publicKey[name].map(function (credential) {
                    return Object.assign({}, credential, {id: b64urlToBuffer(credential.id)});
                });
            }
        });

        return publicKey;
    }

    const loginButton = document.getElementById('btnPasskeyLogin');
    if (loginButton) {
        if (!supported()) {
            return; // the server-rendered box stays hidden
        }

        const box = document.getElementById('passkeyLogin');
        const status = document.getElementById('passkeyLoginStatus');
        box.hidden = false;
        labels.working = loginButton.dataset.working || '';
        labels.failed = loginButton.dataset.failed || '';
        let conditionalAbort = null;
        let conditionalPromise = null;
        let modalStarted = false;

        async function abortConditional() {
            const controller = conditionalAbort;
            const pending = conditionalPromise;
            conditionalAbort = null;
            conditionalPromise = null;
            if (controller !== null) {
                controller.abort();
            }
            if (pending !== null) {
                // Give WebKit a moment to release the pending conditional request before a modal get().
                try {
                    await Promise.race([
                        pending.catch(function () {}),
                        new Promise(function (resolve) { window.setTimeout(resolve, 250); })
                    ]);
                } catch (ignored) {
                    // expected AbortError
                }
            }
        }

        async function modalGet(publicKey) {
            try {
                return await navigator.credentials.get({publicKey: publicKey});
            } catch (error) {
                if (error && error.name === 'OperationError') {
                    // Safari can still consider the just-aborted conditional request pending.
                    await new Promise(function (resolve) { window.setTimeout(resolve, 250); });

                    return navigator.credentials.get({publicKey: publicKey});
                }
                throw error;
            }
        }

        async function completeLogin(credential) {
            const response = credential.response;
            const remember = document.getElementById('remember');
            const result = await post(loginButton.dataset.loginUrl, {
                rawId: bufferToB64url(credential.rawId),
                clientDataJSON: bufferToB64url(response.clientDataJSON),
                authenticatorData: bufferToB64url(response.authenticatorData),
                signature: bufferToB64url(response.signature),
                userHandle: response.userHandle ? bufferToB64url(response.userHandle) : null,
                remember: remember ? remember.checked : false,
                next: loginButton.dataset.next || ''
            });
            window.location.assign(result.redirect || (base + '/'));
        }

        // Decide before the password form is submitted whether the post-login setup prompt should be offered.
        const form = loginButton.closest('form');
        const setupField = document.getElementById('passkeySetupSupported');
        if (form && setupField) {
            let checking = false;
            form.addEventListener('submit', function (event) {
                modalStarted = true;
                void abortConditional();
                if (checking) {
                    event.preventDefault();

                    return;
                }

                event.preventDefault();
                checking = true;
                const username = document.getElementById('username');
                const account = username ? username.value.trim() : '';

                (async function () {
                    let offer = false;
                    if (account !== '' && !isDismissed(account)) {
                        offer = await platformSupported();
                    }
                    setupField.value = offer ? '1' : '';
                    form.submit();
                })();
            });
        }

        loginButton.addEventListener('click', async function () {
            const username = document.getElementById('username');
            modalStarted = true;
            await abortConditional();
            loginButton.disabled = true;
            status.textContent = labels.working;

            try {
                const options = await post(loginButton.dataset.optionsUrl, {
                    username: username ? username.value : ''
                });
                const credential = await modalGet(optionsForCeremony(options, 'get'));
                await completeLogin(credential);
            } catch (error) {
                status.textContent = message(error);
            } finally {
                loginButton.disabled = false;
            }
        });

        // Conditional UI: let iOS/Safari offer stored passkeys in the username autofill.
        // The options are rendered into the page: iOS needs the pending request before the field is focused.
        const conditionalNode = document.getElementById('passkeyLoginOptions');
        if (box.dataset.conditional === '1'
            && conditionalNode
            && typeof window.PublicKeyCredential.isConditionalMediationAvailable === 'function'
            && typeof AbortController === 'function'
        ) {
            const controller = new AbortController();
            conditionalAbort = controller;

            (async function () {
                let available = false;
                try {
                    available = await window.PublicKeyCredential.isConditionalMediationAvailable();
                } catch (ignored) {
                    available = false;
                }
                if (!available || modalStarted || controller.signal.aborted) {
                    if (conditionalAbort === controller) {
                        conditionalAbort = null;
                    }

                    return;
                }

                let options;
                try {
                    options = JSON.parse(conditionalNode.textContent);
                } catch (ignored) {
                    if (conditionalAbort === controller) {
                        conditionalAbort = null;
                    }

                    return;
                }

                if (modalStarted || controller.signal.aborted) {
                    if (conditionalAbort === controller) {
                        conditionalAbort = null;
                    }

                    return;
                }

                try {
                    conditionalPromise = navigator.credentials.get({
                        publicKey: optionsForCeremony(options, 'get'),
                        mediation: 'conditional',
                        signal: controller.signal
                    });
                    const credential = await conditionalPromise;
                    if (credential) {
                        await completeLogin(credential);
                    }
                } catch (error) {
                    if (error && (error.name === 'AbortError' || error.name === 'NotAllowedError')) {
                        return;
                    }
                    status.textContent = message(error);
                } finally {
                    conditionalPromise = null;
                    if (conditionalAbort === controller) {
                        conditionalAbort = null;
                    }
                }
            })();
        }

        return;
    }

    const setup = document.getElementById('passkeySetup');
    if (setup) {
        const nextPath = setup.dataset.next || '/';
        const nextUrl = setup.dataset.nextUrl || (base + nextPath);
        const account = setup.dataset.account || '';
        const setupButton = document.getElementById('btnSetupPasskey');
        const dismissButton = document.getElementById('btnDismissPasskeySetup');
        const status = document.getElementById('passkeySetupStatus');
        labels.working = setupButton ? (setupButton.dataset.working || '') : '';
        labels.failed = setupButton ? (setupButton.dataset.failed || '') : '';

        (async function () {
            if (!(await platformSupported()) || isDismissed(account)) {
                window.location.replace(nextUrl);

                return;
            }

            setup.hidden = false;

            dismissButton.addEventListener('click', function () {
                dismiss(account);
                window.location.assign(nextUrl);
            });

            setupButton.addEventListener('click', async function () {
                setupButton.disabled = true;
                status.textContent = labels.working;

                try {
                    const options = await post(setupButton.dataset.optionsUrl, {});
                    const credential = await navigator.credentials.create({publicKey: optionsForCeremony(options, 'create')});
                    const response = credential.response;
                    const result = await post(setupButton.dataset.registerUrl, {
                        clientDataJSON: bufferToB64url(response.clientDataJSON),
                        attestationObject: bufferToB64url(response.attestationObject),
                        next: nextPath
                    });
                    allowAgain(account);
                    window.location.assign(result.redirect || nextUrl);
                } catch (error) {
                    status.textContent = message(error);
                } finally {
                    setupButton.disabled = false;
                }
            });
        })();

        return;
    }

    const addButton = document.getElementById('btnAddPasskey');
    if (addButton) {
        const form = document.getElementById('passkeyAddForm');
        const unsupported = document.getElementById('passkeyUnsupported');
        const status = document.getElementById('passkeyAddStatus');
        labels.working = addButton.dataset.working || '';
        labels.failed = addButton.dataset.failed || '';
        labels.passwordWrong = addButton.dataset.passwordWrong || '';

        if (!supported()) {
            form.classList.add('d-none');
            unsupported.classList.remove('d-none');
        } else {
            addButton.addEventListener('click', async function () {
                const password = document.getElementById('passkeyPassword');
                if (!password.value) {
                    status.textContent = labels.passwordWrong;
                    password.focus();

                    return;
                }

                addButton.disabled = true;
                status.textContent = labels.working;

                try {
                    const options = await post(addButton.dataset.optionsUrl, {password: password.value});
                    const credential = await navigator.credentials.create({publicKey: optionsForCeremony(options, 'create')});
                    const response = credential.response;
                    const result = await post(addButton.dataset.registerUrl, {
                        clientDataJSON: bufferToB64url(response.clientDataJSON),
                        attestationObject: bufferToB64url(response.attestationObject)
                    });
                    allowAgain(addButton.dataset.account || '');
                    window.location.assign(result.redirect || (base + '/account/passkeys'));
                } catch (error) {
                    status.textContent = message(error);
                } finally {
                    addButton.disabled = false;
                }
            });
        }
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        });
    });
})();
