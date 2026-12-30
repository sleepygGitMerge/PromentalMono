(function () {
    'use strict';

    const root = document.documentElement;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const year = document.getElementById('year');
    if (year) year.textContent = new Date().getFullYear();

    // Theme: an explicit choice is kept in localStorage, otherwise follow the OS setting.
    const themeBtn = document.getElementById('theme-toggle-btn');
    const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
    const storedTheme = () => {
        try { return localStorage.getItem('theme'); } catch (e) { return null; }
    };
    const applyTheme = (dark) => {
        root.classList.toggle('dark', dark);
        if (themeBtn) themeBtn.setAttribute('aria-pressed', String(dark));
    };
    applyTheme(root.classList.contains('dark'));
    darkQuery.addEventListener('change', (e) => {
        if (!storedTheme()) applyTheme(e.matches);
    });
    if (themeBtn) {
        themeBtn.addEventListener('click', () => {
            const dark = !root.classList.contains('dark');
            applyTheme(dark);
            try { localStorage.setItem('theme', dark ? 'dark' : 'light'); } catch (e) {}
        });
    }

    // Mobile menu
    const menuBtn = document.getElementById('mobile-menu-btn');
    const menu = document.getElementById('mobile-menu');
    if (menuBtn && menu) {
        const setMenu = (open) => {
            menu.classList.toggle('hidden', !open);
            menuBtn.setAttribute('aria-expanded', String(open));
            menuBtn.setAttribute('aria-label', open ? 'Zamknij menu' : 'Otwórz menu');
            menuBtn.querySelector('[data-icon="open"]').classList.toggle('hidden', open);
            menuBtn.querySelector('[data-icon="close"]').classList.toggle('hidden', !open);
        };
        menuBtn.addEventListener('click', () => setMenu(menu.classList.contains('hidden')));
        menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setMenu(false)));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !menu.classList.contains('hidden')) {
                setMenu(false);
                menuBtn.focus();
            }
        });
    }

    const header = document.getElementById('header');
    if (header) {
        const onScroll = () => {
            const scrolled = window.scrollY > 10;
            header.classList.toggle('shadow-md', scrolled);
            header.classList.toggle('shadow-sm', !scrolled);
        };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    // Highlight the menu entry of the section currently in view
    const navLinks = document.querySelectorAll('.nav-link[href^="#"]');
    if (navLinks.length && 'IntersectionObserver' in window) {
        const byId = new Map();
        navLinks.forEach((link) => byId.set(link.getAttribute('href').slice(1), link));
        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                navLinks.forEach((link) => link.removeAttribute('aria-current'));
                const active = byId.get(entry.target.id);
                if (active) active.setAttribute('aria-current', 'true');
            });
        }, { rootMargin: '-45% 0px -50% 0px' });
        byId.forEach((_, id) => {
            const section = document.getElementById(id);
            if (section) observer.observe(section);
        });
    }

    // "Czytaj więcej..." toggles
    document.querySelectorAll('.read-more[aria-controls]').forEach((btn) => {
        const target = document.getElementById(btn.getAttribute('aria-controls'));
        if (!target) return;
        btn.addEventListener('click', () => {
            const expanded = btn.getAttribute('aria-expanded') === 'true';
            btn.setAttribute('aria-expanded', String(!expanded));
            target.classList.toggle('hidden', expanded);
        });
    });

    initGallery();
    initContactForm();

    function initGallery() {
        const gallery = document.getElementById('gallery');
        if (!gallery) return;
        const mainImg = document.getElementById('gallery-main-img');
        const thumbContainer = document.getElementById('gallery-thumbnails');
        const thumbs = Array.from(gallery.querySelectorAll('.gallery-thumb'));
        const pauseBtn = document.getElementById('gallery-pause');
        const liveStatus = document.getElementById('gallery-status');
        if (!mainImg || thumbs.length === 0) return;

        const delay = 5000;
        let current = 0;
        let timer = null;
        let pausedByUser = reducedMotion.matches;
        let hovering = false;
        let inView = false;

        const show = (index) => {
            current = (index + thumbs.length) % thumbs.length;
            const thumb = thumbs[current];
            mainImg.style.opacity = '0.5';
            setTimeout(() => {
                mainImg.srcset = thumb.dataset.srcset;
                mainImg.src = thumb.dataset.src;
                mainImg.alt = thumb.dataset.alt;
                mainImg.style.opacity = '1';
            }, 150);

            thumbs.forEach((t, i) => {
                const active = i === current;
                if (active) t.setAttribute('aria-current', 'true');
                else t.removeAttribute('aria-current');
                t.classList.toggle('border-brand-600', active);
                t.classList.toggle('opacity-100', active);
                t.classList.toggle('border-transparent', !active);
                t.classList.toggle('opacity-60', !active);
            });

            if (liveStatus) liveStatus.textContent = `Zdjęcie ${current + 1} z ${thumbs.length}`;

            // Scroll horizontally only, so the page itself does not jump
            const left = thumb.offsetLeft - thumbContainer.clientWidth / 2 + thumb.clientWidth / 2;
            thumbContainer.scrollTo({ left, behavior: reducedMotion.matches ? 'auto' : 'smooth' });
        };

        // Announce slide changes only while the slideshow is not rotating on its own
        const updateTimer = () => {
            clearInterval(timer);
            timer = null;
            if (!pausedByUser && !hovering && inView && !document.hidden) {
                timer = setInterval(() => show(current + 1), delay);
            }
            if (liveStatus) liveStatus.setAttribute('aria-live', timer ? 'off' : 'polite');
        };

        const updatePauseBtn = () => {
            if (!pauseBtn) return;
            pauseBtn.setAttribute('aria-pressed', String(pausedByUser));
            pauseBtn.setAttribute('aria-label', pausedByUser ? 'Wznów pokaz slajdów' : 'Zatrzymaj pokaz slajdów');
            pauseBtn.querySelector('[data-icon="pause"]').classList.toggle('hidden', pausedByUser);
            pauseBtn.querySelector('[data-icon="play"]').classList.toggle('hidden', !pausedByUser);
        };

        const go = (index) => {
            show(index);
            updateTimer();
        };

        document.getElementById('gallery-prev').addEventListener('click', () => go(current - 1));
        document.getElementById('gallery-next').addEventListener('click', () => go(current + 1));
        thumbs.forEach((thumb, i) => thumb.addEventListener('click', () => go(i)));

        if (pauseBtn) {
            pauseBtn.addEventListener('click', () => {
                pausedByUser = !pausedByUser;
                updatePauseBtn();
                updateTimer();
            });
        }

        gallery.addEventListener('mouseenter', () => { hovering = true; updateTimer(); });
        gallery.addEventListener('mouseleave', () => { hovering = false; updateTimer(); });
        gallery.addEventListener('focusin', () => { hovering = true; updateTimer(); });
        gallery.addEventListener('focusout', (e) => {
            if (!gallery.contains(e.relatedTarget)) { hovering = false; updateTimer(); }
        });
        gallery.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowLeft') { e.preventDefault(); go(current - 1); }
            if (e.key === 'ArrowRight') { e.preventDefault(); go(current + 1); }
        });

        let touchX = null;
        mainImg.addEventListener('touchstart', (e) => { touchX = e.touches[0].clientX; }, { passive: true });
        mainImg.addEventListener('touchend', (e) => {
            if (touchX === null) return;
            const dx = e.changedTouches[0].clientX - touchX;
            touchX = null;
            if (Math.abs(dx) > 40) go(dx < 0 ? current + 1 : current - 1);
        });

        document.addEventListener('visibilitychange', updateTimer);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver((entries) => {
                inView = entries[0].isIntersecting;
                updateTimer();
            }).observe(gallery);
        } else {
            inView = true;
        }

        updatePauseBtn();
        updateTimer();
    }

    function initContactForm() {
        const form = document.getElementById('contact-form');
        const status = document.getElementById('form-status');
        if (!form || !status) return;
        const submitBtn = form.querySelector('button[type="submit"]');

        const messages = {
            ok: 'Dziękujemy! Wiadomość została wysłana. Rejestracja odpowie najszybciej, jak to możliwe.',
            invalid: 'Prosimy uzupełnić wszystkie wymagane pola i zaznaczyć zgodę na przetwarzanie danych.',
            error: 'Nie udało się wysłać wiadomości. Prosimy spróbować ponownie lub zadzwonić do rejestracji: 888-972-737.',
        };
        // The live region stays in the DOM and only its content changes, so screen readers announce it
        const setStatus = (kind, reason) => {
            const ok = kind === 'ok';
            const message = document.createElement('p');
            message.textContent = messages[kind] || messages.error;
            message.className = 'rounded-md px-4 py-3 text-sm ' + (ok
                ? 'bg-brand-50 text-brand-700 dark:bg-slate-700 dark:text-brand-400'
                : 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200');
            status.replaceChildren(message);
            if (!ok && reason) {
                const detail = document.createElement('p');
                detail.className = 'mt-2 text-sm text-red-800 dark:text-red-200';
                detail.textContent = reason;
                status.appendChild(detail);
            }
        };

        // Without JavaScript the PHP script redirects back with ?formularz=...
        const params = new URLSearchParams(window.location.search);
        const result = params.get('formularz');
        if (result) {
            setStatus(result, params.get('powod') || '');
            history.replaceState(null, '', window.location.pathname + window.location.hash);
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            submitBtn.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });
                const data = await response.json().catch(() => ({}));
                setStatus(data.status || (response.ok ? 'ok' : 'error'), data.reason || '');
                if (data.status === 'ok') form.reset();
            } catch (err) {
                setStatus('error');
            } finally {
                submitBtn.disabled = false;
            }
        });
    }
})();
