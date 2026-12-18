/* Booking alerts — Web Push service worker (admin). */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (event) { event.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (event) {
  var data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data ? event.data.text() : '' }; }

  var title = data.title || 'New booking request';
  var options = {
    body: data.body || '',
    icon: data.icon || '/icons/icon-192.png',
    tag: data.tag || 'booking',
    renotify: true,
    requireInteraction: true,
    vibrate: [250, 120, 250, 120, 250],
    data: { url: data.url || '/admin/bookings' }
  };

  // app icon er upor pending count (iOS 16.4+ installed app, Android Chrome)
  var badgeJob = Promise.resolve();
  if (typeof data.badge === 'number') {
    try {
      if (data.badge > 0 && self.navigator && self.navigator.setAppBadge) badgeJob = self.navigator.setAppBadge(data.badge);
      else if (self.navigator && self.navigator.clearAppBadge) badgeJob = self.navigator.clearAppBadge();
    } catch (e) {}
  }

  event.waitUntil(Promise.all([
    badgeJob.catch(function () {}),
    self.registration.showNotification(title, options),
    // panel khola thakle page ke bolo "ting ting" sound bajate
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
      list.forEach(function (c) { c.postMessage({ type: 'new-booking' }); });
    })
  ]));
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();
  var url = (event.notification.data && event.notification.data.url) || '/admin/bookings';

  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) {
      var c = list[i];
      if (c.url.indexOf('/admin') !== -1 && 'focus' in c) {
        if ('navigate' in c) { c.navigate(url); }
        return c.focus();
      }
    }
    return self.clients.openWindow(url);
  }));
});
