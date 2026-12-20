import { spawnSync } from 'node:child_process'
import { randomBytes } from 'node:crypto'

const env = {
    ...process.env,
    E2E_APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    E2E_PASSWORD: randomBytes(12).toString('hex'),
    E2E_ADMIN_PASSWORD: randomBytes(12).toString('hex'),
}
const run = (command, args) => spawnSync(command, args, { env, stdio: 'inherit' }).status ?? 1
const compose = (...args) => run('docker', ['compose', '-p', 'linkvideo-e2e', '-f', 'compose.e2e.yaml', ...args])

let code = compose('up', '-d', '--build', '--wait', '--force-recreate')
if (code === 0) code = run('npx', ['playwright', 'test', ...process.argv.slice(2)])
if (code !== 0) compose('logs', '--tail', '15', 'app')
compose('down', '-v')
process.exit(code)
