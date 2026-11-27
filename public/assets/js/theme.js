// Gewähltes Farbschema vor dem ersten Zeichnen setzen (verhindert Aufblitzen).
(function () {
  try {
    var t = localStorage.getItem('meridian-theme');
    if (t === 'light' || t === 'dark') document.documentElement.setAttribute('data-theme', t);
  } catch (e) { /* Speicher nicht verfügbar */ }
})();
