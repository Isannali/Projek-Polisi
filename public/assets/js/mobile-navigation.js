const mobileMenu = document.querySelector('.mobile-nav-menu');
const topbarMenu = document.querySelector('.topbar-menu');
const mobileSidebar = document.getElementById('mobile-navigation');
const mobileBreakpoint = window.matchMedia('(max-width: 1100px)');
const main = document.querySelector('.app-main, .dashboard-main');
let menuTrigger;

function setMobileMenu(open) {
  document.body.classList.toggle('mobile-menu-open', open);
  mobileMenu.setAttribute('aria-expanded', String(open));
  topbarMenu?.setAttribute('aria-expanded', String(open));
  main.inert = open;
  if (open) mobileSidebar.querySelector('a')?.focus();
  else if (mobileBreakpoint.matches) menuTrigger?.focus();
}

for (const trigger of [mobileMenu, topbarMenu].filter(Boolean)) {
  trigger.addEventListener('click', () => {
    menuTrigger = trigger;
    setMobileMenu(trigger.getAttribute('aria-expanded') === 'false');
  });
}
document.querySelector('.mobile-menu-backdrop').addEventListener('click', () => setMobileMenu(false));
document.addEventListener('keydown', (event) => {
  if (mobileMenu.getAttribute('aria-expanded') !== 'true') return;
  if (event.key === 'Escape') setMobileMenu(false);
  if (event.key !== 'Tab') return;
  const controls = [...mobileSidebar.querySelectorAll('a, button:not([disabled])')];
  const index = controls.indexOf(document.activeElement);
  const next = (index + (event.shiftKey ? -1 : 1) + controls.length) % controls.length;
  event.preventDefault();
  controls[next].focus();
});
mobileBreakpoint.addEventListener('change', () => {
  if (mobileMenu.getAttribute('aria-expanded') === 'true') setMobileMenu(false);
});
