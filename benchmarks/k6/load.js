import http from 'k6/http';
import { check } from 'k6';

// Concurrent load test for the network explorer data endpoints.
//
// Start the workbench first (it auto-signs-in the demo analyst):
//
//   vendor/bin/testbench serve --host=127.0.0.1 --port=8000
//
// Then run against a generated dataset:
//
//   BASE_URL=http://127.0.0.1:8000 \
//   NETWORK=<largest network id> PERSON=<account id> GROUP=<largest group id> \
//   VUS=25 DURATION=3m k6 run benchmarks/k6/load.js
//
// Point the app at MySQL/PostgreSQL and a multi-million-row dataset before
// treating the numbers as the real benchmark; the harness in bench.php writes
// the deterministic dataset and lists the ids to use.

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const NETWORK = __ENV.NETWORK || '';
const PERSON = __ENV.PERSON || '';
const GROUP = __ENV.GROUP || '';
const SEARCH = __ENV.SEARCH || '1';
const VUS = Number(__ENV.VUS || 10);
const DURATION = __ENV.DURATION || '2m';

const headers = { Accept: 'application/json' };

export const options = {
  scenarios: {
    overview: {
      executor: 'constant-vus',
      exec: 'overview',
      vus: VUS,
      duration: DURATION,
    },
    open_network: {
      executor: 'constant-vus',
      exec: 'openNetwork',
      vus: VUS,
      duration: DURATION,
      startTime: '1s',
    },
    ego_network: {
      executor: 'constant-vus',
      exec: 'egoNetwork',
      vus: VUS,
      duration: DURATION,
      startTime: '2s',
    },
    search: {
      executor: 'constant-vus',
      exec: 'search',
      vus: Math.max(1, Math.floor(VUS / 2)),
      duration: DURATION,
      startTime: '3s',
    },
  },
  thresholds: {
    'http_req_failed': ['rate<0.01'],
    'http_req_duration{scenario:overview}': ['p(95)<100', 'p(99)<250'],
    'http_req_duration{scenario:open_network}': ['p(95)<100', 'p(99)<250'],
    'http_req_duration{scenario:ego_network}': ['p(95)<100', 'p(99)<250'],
    'http_req_duration{scenario:search}': ['p(95)<100', 'p(99)<250'],
  },
};

function request(path) {
  const response = http.get(`${BASE}${path}`, { headers });

  check(response, {
    'status is 200': (r) => r.status === 200,
    'json response': (r) => (r.headers['Content-Type'] || '').includes('application/json'),
  });

  return response;
}

export function overview() {
  request('/admin/network-explorer/overview');
}

export function openNetwork() {
  if (!NETWORK) {
    return;
  }

  request(`/admin/network-explorer/networks/${encodeURIComponent(NETWORK)}`);
}

export function egoNetwork() {
  if (!PERSON) {
    return;
  }

  request(`/admin/network-explorer/follows/people/${encodeURIComponent(PERSON)}/ego?hops=2`);
}

export function search() {
  request(`/admin/network-explorer/search?q=${encodeURIComponent(SEARCH)}`);
}
