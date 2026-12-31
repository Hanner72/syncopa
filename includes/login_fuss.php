<?php
// includes/login_fuss.php
// Gemeinsamer Abschluss der öffentlichen Anmeldeseiten: App-Installation und Hell/Dunkel-Schalter.
?>
    <script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function() {
            navigator.serviceWorker.register('sw.js').catch(function() {});
        });
    }
    const t=document.getElementById('themeToggle'),h=document.documentElement,s=localStorage.getItem('theme')||'light';
    h.setAttribute('data-theme',s);t.querySelector('i').className=s==='light'?'bi bi-moon':'bi bi-sun';
    t.onclick=()=>{const n=h.getAttribute('data-theme')==='light'?'dark':'light';h.setAttribute('data-theme',n);localStorage.setItem('theme',n);t.querySelector('i').className=n==='light'?'bi bi-moon':'bi bi-sun'};
    </script>
</body>
</html>
