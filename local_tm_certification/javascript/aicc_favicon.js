(function() {
    function apply() {
        var icon = document.getElementById('aicc-favicon');
        if (!icon) {
            return;
        }
        var href = icon.getAttribute('href') || '';
        if (!href) {
            return;
        }
        var links = document.querySelectorAll('link[rel="icon"], link[rel="shortcut icon"], link[rel="apple-touch-icon"]');
        for (var i = 0; i < links.length; i++) {
            var node = links[i];
            if (node.id === 'aicc-favicon' || node.id === 'aicc-favicon-shortcut') {
                node.setAttribute('href', href);
                continue;
            }
            if (node.parentNode) {
                node.parentNode.removeChild(node);
            }
        }
    }

    apply();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', apply);
    }
})();
