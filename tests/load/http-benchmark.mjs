const BASE_URL = (process.env.BASE_URL || 'https://founduhostingukpl-production.up.railway.app').replace(/\/$/, '');

function percentile(sorted, p) {
    if (sorted.length === 0) return 0;
    const idx = Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1);
    return sorted[idx];
}

function formatMs(ms) {
    return ms >= 1000 ? `${(ms / 1000).toFixed(2)}s` : `${Math.round(ms)}ms`;
}

async function measureEndpoint(method, path, body = null, headers = {}) {
    const start = performance.now();
    const res = await fetch(`${BASE_URL}${path}`, {
        method,
        headers,
        body,
        redirect: 'manual',
    });
    await res.arrayBuffer();
    const duration = performance.now() - start;
    return { status: res.status, duration, setCookie: res.headers.getSetCookie?.() || [] };
}

async function getAuthenticatedCookie() {
    const loginPageRes = await fetch(`${BASE_URL}/login`, { redirect: 'manual' });
    const html = await loginPageRes.text();
    const tokenMatch = html.match(/name="_token"\s+value="([^"]+)"/);
    const cookies = (loginPageRes.headers.getSetCookie?.() || []).map((c) => c.split(';')[0]);
    if (!tokenMatch) return '';

    const form = new URLSearchParams({
        _token: tokenMatch[1],
        email: process.env.ADMIN_EMAIL || 'admin@foundu.test',
        password: process.env.ADMIN_PASSWORD || 'password',
    });

    const postRes = await fetch(`${BASE_URL}/login`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            Cookie: cookies.join('; '),
        },
        body: form.toString(),
        redirect: 'manual',
    });
    const nextCookies = (postRes.headers.getSetCookie?.() || []).map((c) => c.split(';')[0]);
    return (nextCookies.length ? nextCookies : cookies).join('; ');
}

console.log(`Target URL: ${BASE_URL}\n`);
console.log('=== 1. ENDPOINT RESPONSE TIME (Bab 3.2.2) ===');

const cookieHeader = await getAuthenticatedCookie();
const endpoints = [
    { name: '/up (Healthcheck)', method: 'GET', path: '/up', auth: false },
    { name: '/ (Home Redirect)', method: 'GET', path: '/', auth: false },
    { name: '/login', method: 'GET', path: '/login', auth: false },
    { name: '/register', method: 'GET', path: '/register', auth: false },
    { name: '/items', method: 'GET', path: '/items', auth: true },
    { name: '/admin/dashboard', method: 'GET', path: '/admin/dashboard', auth: true },
    { name: '/admin/categories', method: 'GET', path: '/admin/categories', auth: true },
    { name: '/admin/reports', method: 'GET', path: '/admin/reports', auth: true },
];

const endpointRows = [];
for (const ep of endpoints) {
    const headers = ep.auth && cookieHeader ? { Cookie: cookieHeader } : {};
    const res = await measureEndpoint(ep.method, ep.path, null, headers);
    const pass = res.status >= 200 && res.status < 400;
    endpointRows.push({
        Endpoint: ep.name,
        Method: ep.method,
        Status: res.status,
        'Response Time': formatMs(res.duration),
        Result: pass ? 'PASS' : 'FAIL',
    });
}
console.table(endpointRows);

console.log('\n=== 2. LOAD TESTING (Bab 4.3.1 & 4.3.2) ===');

async function runLoadStage(label, vus, durationSec) {
    const latencies = [];
    let success = 0;
    let failed = 0;
    const deadline = Date.now() + durationSec * 1000;
    const startedAt = Date.now();

    const worker = async (id) => {
        const paths = ['/up', '/login', '/items'];
        let i = 0;
        while (Date.now() < deadline) {
            const p = paths[(id + i++) % paths.length];
            const headers = p === '/items' && cookieHeader ? { Cookie: cookieHeader } : {};
            const t0 = performance.now();
            try {
                const r = await fetch(`${BASE_URL}${p}`, { headers, redirect: 'manual' });
                await r.arrayBuffer();
                const dt = performance.now() - t0;
                latencies.push(dt);
                if (r.status >= 200 && r.status < 400) success++;
                else failed++;
            } catch {
                latencies.push(performance.now() - t0);
                failed++;
            }
        }
    };

    await Promise.all(Array.from({ length: vus }, (_, i) => worker(i)));
    const elapsedSec = (Date.now() - startedAt) / 1000;
    latencies.sort((a, b) => a - b);
    const total = success + failed;
    const avg = latencies.reduce((a, b) => a + b, 0) / Math.max(1, latencies.length);

    return {
        Scenario: label,
        VUs: vus,
        'Duration(s)': elapsedSec.toFixed(1),
        'Req/s': (total / elapsedSec).toFixed(2),
        Successful: success,
        Failed: failed,
        'Error Rate': `${((failed / Math.max(1, total)) * 100).toFixed(2)}%`,
        Avg: formatMs(avg),
        p90: formatMs(percentile(latencies, 90)),
        p95: formatMs(percentile(latencies, 95)),
        Max: formatMs(latencies[latencies.length - 1] || 0),
    };
}

const loadResults = [];
loadResults.push(await runLoadStage('Normal Load', 10, 15));
loadResults.push(await runLoadStage('Peak Load', 30, 15));
loadResults.push(await runLoadStage('Stress Test', 60, 15));
console.table(loadResults);
