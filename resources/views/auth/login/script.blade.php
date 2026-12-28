{{-- Sign-in page: messages from the last session don't carry over; the demo buttons fill in the form and sign in. --}}
<script>
@verbatim
(function () {
  const toasts = $('#toasts'); if (toasts) toasts.innerHTML = '';
  try { sessionStorage.setItem(CONFIG.storageKey + ':toasts', 'null'); } catch (e) { /* ignore */ }
  const form = $('#login-form');
  const err = $('.form-error', form);
  form.addEventListener('submit', (e) => {
    if ($('#l-user').value.trim() && $('#l-pass').value) return;
    e.preventDefault();
    err.textContent = 'Enter your username and password.'; err.hidden = false;
  });
  $$('.demo', form).forEach((b) => b.addEventListener('click', () => {
    $('#l-user').value = b.dataset.username;
    $('#l-pass').value = form.dataset.demoPassword;
    const as = $(`input[name="role"][value="${b.dataset.role}"]`, form); if (as) as.checked = true;
    form.requestSubmit();
  }));
  $('#l-user').focus();
})();
@endverbatim
</script>
