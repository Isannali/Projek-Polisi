/* ===========================================================
   SENLERT — sprite ikon garis (stroke 24x24, warna mengikuti currentColor)
   Dipakai lewat <svg class="icon"><use href="#ic-…"/></svg>.
   =========================================================== */
(function () {
  var sprite = '' +
    '<svg xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true">' +
    '<symbol id="ic-logo" viewBox="0 0 24 24"><path d="M4 12a8 8 0 1 1 3.2 6.4L4 20l1.6-3.6A8 8 0 0 1 4 12z"/><path d="M9 15v-3M12 15V9M15 15v-5"/></symbol>' +
    '<symbol id="ic-grid" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></symbol>' +
    '<symbol id="ic-ticket" viewBox="0 0 24 24"><path d="M3 8a2 2 0 0 0 0 4v4h18v-4a2 2 0 0 1 0-4V6H3z"/><path d="M14 6v12" stroke-dasharray="2 2"/></symbol>' +
    '<symbol id="ic-chart" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></symbol>' +
    '<symbol id="ic-trend" viewBox="0 0 24 24"><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></symbol>' +
    '<symbol id="ic-briefcase" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 13h18"/></symbol>' +
    '<symbol id="ic-gauge" viewBox="0 0 24 24"><path d="M3 18a9 9 0 0 1 18 0"/><path d="M12 18l5-6"/><circle cx="12" cy="18" r="1.3"/></symbol>' +
    '<symbol id="ic-target" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/></symbol>' +
    '<symbol id="ic-doc" viewBox="0 0 24 24"><path d="M6 3h8l4 4v14H6z"/><path d="M14 3v5h5M9 12h6M9 16h6"/></symbol>' +
    '<symbol id="ic-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="8" stroke-dasharray="3 3"/></symbol>' +
    '<symbol id="ic-arrow-right" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>' +
    '<symbol id="ic-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></symbol>' +
    '<symbol id="ic-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>' +
    '<symbol id="ic-alert" viewBox="0 0 24 24"><path d="M12 3 2 21h20L12 3z"/><path d="M12 10v5M12 18v.5"/></symbol>' +
    '<symbol id="ic-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>' +
    '<symbol id="ic-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></symbol>' +
    '<symbol id="ic-map-pin" viewBox="0 0 24 24"><path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></symbol>' +
    '<symbol id="ic-bell" viewBox="0 0 24 24"><path d="M18 16V11a6 6 0 0 0-12 0v5l-2 2h16l-2-2M10 21a2 2 0 0 0 4 0"/></symbol>' +
    '<symbol id="ic-menu" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></symbol>' +
    '<symbol id="ic-check-shield" viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/><path d="M8.5 12l2.5 2.5L15.5 10"/></symbol>' +
    '<symbol id="ic-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.3 9.3a2.8 2.8 0 1 1 4.2 2.4c-.9.5-1.5 1.1-1.5 2.1"/><path d="M12 17.2h.01"/></symbol>' +
    '<symbol id="ic-chat" viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 21l1.9-5.2A8 8 0 1 1 21 12z"/></symbol>' +
    '<symbol id="ic-flag" viewBox="0 0 24 24"><path d="M5 21V4M5 4h11l-2 4 2 4H5"/></symbol>' +
    '<symbol id="sn-tiktok" viewBox="0 0 24 24"><path d="M14 4v11a3 3 0 1 1-3-3"/><path d="M14 4c0 2 2 4 5 4"/></symbol>' +
    '<symbol id="sn-instagram" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8"/></symbol>' +
    '<symbol id="sn-facebook" viewBox="0 0 24 24"><path d="M15 3h-2.5C10 3 9 4.5 9 6.5V10H6v3h3v8h3v-8h3l.5-3H12V7c0-.6.4-1 1-1h2z"/></symbol>' +
    '<symbol id="sn-youtube" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="4"/><path d="M10 9v6l5-3z"/></symbol>' +
    '<symbol id="sn-x" viewBox="0 0 24 24"><path d="M5 5l14 14M19 5 5 19"/></symbol>' +
    '<symbol id="sn-threads" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><path d="M15 10c0-1.5-1.3-2.5-3-2.5S9 8.5 9 10s1 2 3 2.5 3 1 3 2.5-1.3 2.5-3 2.5-3-1-3-2.5"/></symbol>' +
    '<symbol id="sn-media" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 8h6M7 12h10M7 16h10"/></symbol>' +
    '</svg>';
  document.body.insertAdjacentHTML('afterbegin', sprite);
})();
