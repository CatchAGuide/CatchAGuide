<script>
    document.querySelectorAll('[data-bo-autosubmit]').forEach(function (select) {
        select.addEventListener('change', function () { select.form.submit(); });
    });
</script>
