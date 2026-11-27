const C = "todo-v5",
    SHELL = [
        "offline.html",
        "style.css",
        "script.js",
        "manifest.json",
        "icons/icon-192.png",
        "icons/icon-512.png",
    ];

self.oninstall = (e) => {
    e.waitUntil(caches.open(C).then((c) => c.addAll(SHELL)));
    self.skipWaiting();
};

self.onactivate = (e) =>
    e.waitUntil(
        caches
            .keys()
            .then((k) =>
                Promise.all(k.filter((x) => x !== C).map((x) => caches.delete(x))),
            )
            .then(() => clients.claim()),
    );

const save = (req, res) => {
    if (res.ok) caches.open(C).then((c) => c.put(req, res.clone()));
    return res;
};

const pageKey = (url) => {
    const u = new URL(url, location.href);
    const p = u.searchParams.get("page") === "shared" ? "shared" : "personal";
    const path = u.pathname.endsWith("/") ? u.pathname + "index.php" : u.pathname;
    return new Request(`${u.origin}${path}?page=${p}`);
};
const cacheable = (url) =>
    !new URL(url, location.href).searchParams.has("edit");

self.onfetch = (e) => {
    const r = e.request,
        u = new URL(r.url);
    if (r.method !== "GET" || u.origin !== location.origin) return;

    if (r.mode === "navigate") {
        const key = pageKey(r.url);
        e.respondWith(
            fetch(r.url, {
                signal: AbortSignal.timeout(4000),
                credentials: "same-origin",
            })
                .then((res) => {
                    if (res.status >= 500) throw new Error("server error");
                    return cacheable(r.url) ? save(key, res) : res;
                })
                .catch(() =>
                    caches.match(key).then((m) => m || caches.match("offline.html")),
                ),
        );
    } else if (u.pathname.includes("/uploads/"))
        e.respondWith(
            caches.match(r).then((m) => m || fetch(r).then((res) => save(r, res))),
        );
    else if (SHELL.some((a) => u.pathname.endsWith(a)))
        e.respondWith(
            caches.match(r).then((m) => {
                const n = fetch(r)
                    .then((res) => save(r, res))
                    .catch(() => m);
                return m || n;
            }),
        );
};

self.onmessage = (e) => {
    if (e.data?.type !== "cache-page") return;
    const { url, assets = [] } = e.data;
    e.waitUntil(
        (async () => {
            const c = await caches.open(C);
            await Promise.allSettled(
                assets
                    .filter((a) => new URL(a).origin === location.origin)
                    .map((a) => c.add(a)),
            );
            if (!cacheable(url)) return;
            const res = await fetch(url, { credentials: "same-origin" }).catch(
                () => null,
            );
            if (res?.ok) await c.put(pageKey(url), res);
        })(),
    );
};

self.onnotificationclick = (e) => {
    e.notification.close();
    e.waitUntil(
        clients
            .matchAll({ type: "window" })
            .then((l) => (l[0] ? l[0].focus() : clients.openWindow("./"))),
    );
};
