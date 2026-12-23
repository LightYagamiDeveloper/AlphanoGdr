/* Statistiche Master: i nomi arrivano dal database e restano sempre testo, mai markup. */
function masterNameHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[character]));
}
