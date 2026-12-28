import { optimizer } from '@electron-toolkit/utils';

// NativePHP calls optimizer.watchWindowShortcuts(window) for every window. Without "zoom: true" that helper
// swallows Ctrl - and Ctrl Shift + before the page sees them, so our own zoom
// (resources/views/partials/zoom.blade.php) worked in a browser but not in the desktop app.
const watch = optimizer.watchWindowShortcuts;

optimizer.watchWindowShortcuts = (window, options) => watch.call(optimizer, window, { ...options, zoom: true });
