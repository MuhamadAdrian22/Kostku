// Interaksi kecil agar antarmuka terasa responsif tanpa dependensi eksternal.
document.addEventListener('change', function (event) {
  if (event.target.matches('input[type="file"]')) {
    const files = Array.from(event.target.files || []);
    if (files.some(file => file.size > 5 * 1024 * 1024)) {
      alert('Setiap foto maksimal 5 MB. Silakan pilih ulang.');
      event.target.value = '';
      return;
    }
    const hint = event.target.closest('.uploadbox')?.querySelector('.smalltext');
    if (hint && files.length) hint.textContent = files.length + ' foto dipilih. Pastikan urutan pertama adalah foto tampak depan jika dijadikan cover.';
  }
});
