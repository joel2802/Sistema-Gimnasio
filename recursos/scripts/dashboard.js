document.addEventListener('DOMContentLoaded', function () {

    const items = document.querySelectorAll('.menu-item');

    items.forEach(function (item) {
        const toggle = item.querySelector('.submenu-toggle');
        const submenu = item.querySelector('.submenu');

        if (!toggle || !submenu) {
            return;
        }

        // Si el <li> ya viene marcado como "abierto" desde el HTML
        // (porque estamos parados en esa sección), calculamos su alto
        // real ahora mismo, para que no se corte sin importar cuántos
        // mantenimientos tenga la lista.
        if (item.classList.contains('abierto')) {
            submenu.style.maxHeight = submenu.scrollHeight + 'px';
        }

        toggle.addEventListener('click', function (e) {
            e.preventDefault(); // evita que "#" recargue la página

            const yaEstaAbierto = item.classList.contains('abierto');

            if (yaEstaAbierto) {
                item.classList.remove('abierto');
                submenu.style.maxHeight = '0px';
            } else {
                item.classList.add('abierto');
                // scrollHeight = alto real que ocupa el contenido,
                // sin importar si tiene 3 ítems o 30.
                submenu.style.maxHeight = submenu.scrollHeight + 'px';
            }
        });
    });

});