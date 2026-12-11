<?php
// Render live-site Blade views with this app's Blade engine (read-only copies).
// usage: php render.php <views_dir> <view.name> <out.html>
[$_, $dir, $view, $out] = $argv;
chdir('/home/user/cet-command-centre');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['view.compiled' => '/tmp/claude-0/s/181899906569/scratchpad/port/compiled']);
$blade = app('blade.compiler');
$blade->directive('vite', fn () => "<?php echo '<!--VITE-->'; ?>");
$blade->directive('fluxScripts', fn () => "<?php echo '<!--FLUXSCRIPTS-->'; ?>");
$blade->directive('livewireStyles', fn () => "<?php echo '<!--LWSTYLES-->'; ?>");
$blade->directive('livewireScripts', fn () => "<?php echo '<!--LWSCRIPTS-->'; ?>");
$f = new Illuminate\View\FileViewFinder(app('files'), [$dir]);
$factory = new Illuminate\View\Factory(app('view.engine.resolver'), $f, app('events'));
$factory->setContainer(app());
$factory->share('__env', $factory);
$factory->share('errors', new Illuminate\Support\ViewErrorBag);
app()->instance('view', $factory);
file_put_contents($out, $factory->make($view)->render());
echo "ok\n";
