import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'https://founduhostingukpl-production.up.railway.app';

export const options = {
    stages: [
        { duration: '30s', target: 10 }, // Normal load
        { duration: '30s', target: 30 }, // Peak load
        { duration: '30s', target: 60 }, // Stress test
        { duration: '15s', target: 0 },  // Ramp down
    ],
    thresholds: {
        http_req_failed: ['rate<0.05'],
        http_req_duration: ['p(95)<3000'],
    },
};

export default function () {
    const resUp = http.get(`${BASE_URL}/up`);
    check(resUp, { 'healthcheck 200': (r) => r.status === 200 });

    const resLogin = http.get(`${BASE_URL}/login`);
    check(resLogin, { 'login page 200': (r) => r.status === 200 });

    sleep(1);
}
