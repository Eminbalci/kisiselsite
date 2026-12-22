<?php
declare(strict_types=1);

if (basename($_SERVER['PHP_SELF'] ?? '') === basename(__FILE__)) {
    http_response_code(404);
    exit();
}
?>
            </main>
        </div>
    </div>
    <script>
        (function () {
            const sidebar = document.getElementById('admin-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            const menuBtn = document.getElementById('admin-menu-btn');
            const themeBtn = document.getElementById('admin-theme-btn');

            function toggleSidebar(open) {
                if (!sidebar || !backdrop) return;
                sidebar.classList.toggle('open', open);
                backdrop.classList.toggle('open', open);
            }
            if (menuBtn) {
                menuBtn.addEventListener('click', () => toggleSidebar(!sidebar.classList.contains('open')));
            }
            if (backdrop) {
                backdrop.addEventListener('click', () => toggleSidebar(false));
            }
            if (themeBtn) {
                themeBtn.addEventListener('click', () => {
                    const isLight = document.documentElement.getAttribute('data-theme') === 'light';
                    if (isLight) {
                        document.documentElement.removeAttribute('data-theme');
                        localStorage.setItem('admin_theme', 'dark');
                    } else {
                        document.documentElement.setAttribute('data-theme', 'light');
                        localStorage.setItem('admin_theme', 'light');
                    }
                });
            }
        })();
    </script>
</body>
</html>
