<footer class="border-t border-black/5 py-10">
    <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-6 px-6 md:flex-row">
        <div class="flex items-center gap-2">
            <svg width="34" height="34" viewBox="0 0 100 100" aria-hidden="true">
                <path
                    d="M50 4C30 4 14 20 14 40c0 26 36 56 36 56s36-30 36-56C86 20 70 4 50 4z"
                    fill="#FF5155"
                ></path>
                <path
                    d="M50 52c-1.5 0-3-.6-4.1-1.7l-8.6-8.6a7.6 7.6 0 0 1 0-10.8 7.6 7.6 0 0 1 10.8 0l1.9 1.9 1.9-1.9a7.6 7.6 0 0 1 10.8 0 7.6 7.6 0 0 1 0 10.8l-8.6 8.6A5.8 5.8 0 0 1 50 52z"
                    fill="#fff"
                ></path>
            </svg>

            <span class="text-xl font-extrabold tracking-tight" style="color:#242A32">
                Resc<span style="color:#FF5155">Me</span>
            </span>
        </div>

        <p class="text-sm opacity-50" data-i18n="footer.tagline">© 2026 RescMe. Help is one tap away.</p>

        <div class="flex gap-6 text-sm font-medium opacity-70">
            <a href="/terms" class="hover:opacity-100" data-i18n="footer.terms">Terms</a>
            <a href="#contact" id="open-contact-modal" class="hover:opacity-100" data-i18n="footer.contact">Contact</a>
        </div>
    </div>
</footer>
@include('components.contact-modal')
