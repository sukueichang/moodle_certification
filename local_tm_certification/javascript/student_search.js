(function() {
    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function() {
        var form = document.getElementById('aicc-student-search-form');
        var loading = document.querySelector('.aicc-stu-loading');
        if (!form || !loading) {
            return;
        }
        form.addEventListener('submit', function() {
            loading.hidden = false;
        });
    });
})();
