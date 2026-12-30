/**
 * Runs a rendered script as a browser would. Reads the script and a list of
 * steps from stdin, and writes the requests which the script made to stdout.
 *
 * Steps are either an error event, or {"wait": seconds}.
 */

const vm = require('vm');
const { script, steps } = JSON.parse(require('fs').readFileSync(0, 'utf8'));

const requests = [];
const listeners = [];
let now = 1000000;

const context = {
    window: { addEventListener: (name, listener) => listeners.push([name, listener]) },
    fetch: (url, options) => {
        requests.push({ url, ...options, body: JSON.parse(options.body) });

        return Promise.reject(new Error('Offline'));
    },
    Date: { now: () => now },
};

const before = Object.keys(context);
vm.createContext(context);
vm.runInContext(script, context);

for (const step of steps) {
    if (step.wait) {
        now += step.wait * 1000;
    } else {
        listeners.filter(([name]) => name === 'error').forEach(([, listener]) => listener(step));
    }
}

// Declarations such as const are not properties of the context, so ask for them.
const globals = Object.keys(context).filter((name) => !before.includes(name))
    .concat(['endpoint', 'reported', 'remaining', 'limit'].filter((name) => vm.runInContext(`typeof ${name}`, context) !== 'undefined'));

process.on('exit', () => process.stdout.write(JSON.stringify({ requests, globals })));
