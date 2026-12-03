/** localStorage sicuro: in navigazione privata o con storage bloccato non lancia errori. */
const storage = {
  get(k) { try { return localStorage.getItem(k); } catch { return null; } },
  set(k, v) { try { localStorage.setItem(k, v); } catch { /* ignora */ } },
  /** Cancella i progressi locali dei giochi (blocchi salvati, livello aperto, modalita' prova): servono quando cambia profilo o sessione. */
  pulisciProgressi() {
    try {
      Object.keys(localStorage).filter((k) => k.startsWith('od_papere_')).forEach((k) => localStorage.removeItem(k));
    } catch { /* ignora */ }
  },
};
