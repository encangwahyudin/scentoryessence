/* Shared theme controller. The initial theme is applied by the tiny head script
   before CSS is painted; this file only creates controls and handles changes. */
(function () {
    'use strict';
    var KEY = 'scentory-theme';
    function getTheme() {
        try {
            var value = localStorage.getItem(KEY) || 'dark';
            return value === 'light' ? 'light' : 'dark';
        } catch (e) { return document.documentElement.getAttribute('data-theme') || 'dark'; }
    }
    function setTheme(value) {
        value = value === 'light' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', value);
        try { localStorage.setItem(KEY, value); } catch (e) {}
        document.querySelectorAll('.theme-toggle').forEach(updateButton);
    }
    function updateButton(button) {
        var light = document.documentElement.getAttribute('data-theme') === 'light';
        var label = button.querySelector('.theme-toggle-label');
        if (label) label.textContent = light ? '☀ Tema Terang' : '☾ Tema Gelap';
        button.setAttribute('aria-pressed', light ? 'true' : 'false');
        button.setAttribute('title', light ? 'Ganti ke tema gelap' : 'Ganti ke tema terang');
    }
    function buildControl(id) {
        var host = document.getElementById(id);
        if (!host || host.getAttribute('data-ready') === '1') return;
        host.setAttribute('data-ready', '1');
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'theme-toggle';
        button.setAttribute('aria-label', 'Ganti tema');
        var label = document.createElement('span');
        label.className = 'theme-toggle-label';
        button.appendChild(label);
        button.addEventListener('click', function () {
            setTheme(document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light');
        });
        host.appendChild(button);
        updateButton(button);
    }
    function init() {
        setTheme(getTheme());
        buildControl('landing-theme-control');
        buildControl('dashboard-theme-control');
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
