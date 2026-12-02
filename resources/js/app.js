import './bootstrap';
import * as Turbo from '@hotwired/turbo';
import './ui';

window.Turbo = Turbo;

// Turbo's default progress-bar delay is 500ms, tuned for apps with no other
// loading feedback. This app already disables the clicked submit button on
// form posts (see esChrome in admin.blade.php), so the bar only needs to
// cover plain link navigations — shortening the delay makes it appear fast
// enough to read as "responding immediately" instead of "frozen, then a
// flash of blue".
Turbo.setProgressBarDelay(100);
