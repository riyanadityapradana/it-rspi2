(function () {
    'use strict';

    var root = document.querySelector('[data-imu]');
    if (!root) return;

    var tabs = Array.from(root.querySelectorAll('[role="tab"]'));

    function activate(selectedTab) {
        tabs.forEach(function (tab) {
            var active = tab === selectedTab;
            tab.classList.toggle('active', active);
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            var panel = document.getElementById(tab.getAttribute('aria-controls'));
            if (panel) panel.hidden = !active;
        });
    }

    tabs.forEach(function (tab, index) {
        tab.addEventListener('click', function () {
            activate(tab);
        });
        tab.addEventListener('keydown', function (event) {
            var nextIndex;
            switch (event.key) {
                case 'ArrowRight': nextIndex = (index + 1) % tabs.length; break;
                case 'ArrowLeft': nextIndex = (index - 1 + tabs.length) % tabs.length; break;
                case 'Home': nextIndex = 0; break;
                case 'End': nextIndex = tabs.length - 1; break;
                default: return;
            }
            event.preventDefault();
            activate(tabs[nextIndex]);
            tabs[nextIndex].focus();
        });
    });

    // Every visit starts at Input Harian; tab switches retain the existing panels.
    if (tabs.length) activate(tabs[0]);
}());
