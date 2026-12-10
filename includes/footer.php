            </main>
            <footer>
                <span>Sistem Informasi Akademik</span>
                <strong>UHAMKA</strong>
            </footer>
        </div>
    </div>

    <script>
        (() => {
            const button = document.getElementById('menu-toggle');
            const sidebar = document.getElementById('app-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            const setMenu = (open) => {
                document.body.classList.toggle('menu-open', open);
                button.setAttribute('aria-expanded', String(open));
                backdrop.hidden = !open;
                if (open) sidebar.querySelector('a').focus();
            };
            button.addEventListener('click', () => setMenu(button.getAttribute('aria-expanded') !== 'true'));
            backdrop.addEventListener('click', () => setMenu(false));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
                    setMenu(false);
                    button.focus();
                }
            });
        })();
    </script>
</body>
</html>
