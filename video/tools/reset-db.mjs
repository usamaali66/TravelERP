// Rebuilds the isolated video database: fresh schema, base seed, DemoSeeder, video demo extras,
// then runs the app's own scheduled commands once so alerts and reminders exist.
import { runPhp } from './app.mjs';

const steps = [
  ['artisan', 'migrate:fresh', '--seed', '--force', '--no-interaction'],
  ['artisan', 'db:seed', '--class=DemoSeeder', '--force', '--no-interaction'],
  ['artisan', 'tinker', '--execute', "require base_path('video/tools/demo-extras.php');"],
  ['artisan', 'payments:due-alerts'],
  ['artisan', 'flights:remind'],
  ['artisan', 'followups:flag-overdue'],
  ['artisan', 'targets:check'],
];

for (const args of steps) {
  console.log('>', args.join(' '));
  const code = await new Promise((resolve) => runPhp(args).on('exit', resolve));
  if (code !== 0) {
    console.error('Step failed:', args.join(' '));
    process.exit(code ?? 1);
  }
}
console.log('Video database ready.');
