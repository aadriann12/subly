const cache = "sc-static-1";
const files = ["/offline.html", "/mark.svg", "/192.png", "/512.png"];
self.addEventListener("install", (e) =>
  e.waitUntil(caches.open(cache).then((c) => c.addAll(files))),
);
self.addEventListener("fetch", (e) => {
  const u = new URL(e.request.url);
  if (u.origin !== self.location.origin || e.request.method !== "GET") return;
  if (files.includes(u.pathname))
    e.respondWith(caches.match(e.request).then((r) => r || fetch(e.request)));
  else if (e.request.mode === "navigate")
    e.respondWith(fetch(e.request).catch(() => caches.match("/offline.html")));
});
self.addEventListener("push", (e) =>
  e.waitUntil(
    self.registration.showNotification("Subly", {
      body: "Nuevos avisos · New alerts",
      tag: e.data.json().tag,
      icon: "/192.png",
    }),
  ),
);
self.addEventListener("notificationclick", (e) => {
  e.notification.close();
  e.waitUntil(clients.openWindow("/panel"));
});
