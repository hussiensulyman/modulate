import test from 'node:test';
import assert from 'node:assert/strict';
import { parseCommandSpec } from '../command';

test('parseCommandSpec defaults to local php artisan command', () => {
  const spec = parseCommandSpec(undefined);

  assert.equal(spec.binary, 'php');
  assert.deepEqual(spec.args, ['artisan', 'modulate:check', '--json']);
});

test('parseCommandSpec supports Laravel Sail and Docker Compose commands', () => {
  const sail = parseCommandSpec('./vendor/bin/sail artisan modulate:check --json');
  assert.equal(sail.binary, './vendor/bin/sail');
  assert.deepEqual(sail.args, ['artisan', 'modulate:check', '--json']);

  const docker = parseCommandSpec('docker compose exec -T app php artisan modulate:check', true);
  assert.equal(docker.binary, 'docker');
  assert.deepEqual(docker.args, ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'modulate:check', '--json', '--use-ast']);
});

test('parseCommandSpec preserves quoted executable paths with spaces', () => {
  const spec = parseCommandSpec('"/Applications/PHP 8.3/bin/php" artisan modulate:check --json', true);

  assert.equal(spec.binary, '/Applications/PHP 8.3/bin/php');
  assert.deepEqual(spec.args, ['artisan', 'modulate:check', '--json', '--use-ast']);
});
