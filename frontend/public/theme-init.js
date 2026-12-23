// Applies the saved colour theme before the page is drawn, so dark mode never flashes white.
// Kept as a file (not inline) because the Content-Security-Policy allows only same-origin scripts.
(function () {
  var pref = 'system'
  try { pref = localStorage.getItem('utp-theme') || 'system' } catch (e) { /* storage blocked */ }
  var dark = pref === 'dark' || (pref === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches)
  document.documentElement.classList.toggle('dark', dark)
})()
