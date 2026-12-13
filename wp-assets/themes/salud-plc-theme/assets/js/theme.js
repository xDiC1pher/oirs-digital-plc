/* Control ligero del menu responsivo del portal institucional */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var boton = document.getElementById('plc-menu-toggle');
        var menu = document.getElementById('plc-nav-menu');

        if (!boton || !menu) {
            return;
        }

        boton.addEventListener('click', function () {
            var abierto = menu.classList.toggle('is-open');
            boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
        });
    });
})();