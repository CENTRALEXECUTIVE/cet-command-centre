<?php
// Render Livewire-based frontend pages: <livewire:x.y /> -> @include('livewire.x.y'), x-frontend:: -> frontend/layouts.
[$_, $dir, $view, $out, $route] = $argv + [4 => ''];
chdir('/home/user/cet-command-centre');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['view.compiled' => '/tmp/claude-0/s/181899906569/scratchpad/port/compiled2', 'app.url' => 'https://centralexecutivetransfers.co.uk']);
@mkdir('/tmp/claude-0/s/181899906569/scratchpad/port/compiled2');
url()->forceRootUrl('https://centralexecutivetransfers.co.uk'); url()->forceScheme('https');
$blade = app('blade.compiler');
foreach (['vite' => 'VITE', 'fluxScripts' => 'FLUXSCRIPTS', 'livewireStyles' => 'LWSTYLES', 'livewireScripts' => 'LWSCRIPTS', 'fluxAppearance' => 'FLUXAPPEARANCE'] as $d => $m) {
    $blade->directive($d, fn () => "<?php echo '<!--$m-->'; ?>");
}
$blade->precompiler(fn ($v) => str_replace(['<x-frontend::app>', '</x-frontend::app>'], ['<x-app>', '</x-app>'], preg_replace('/<livewire:([\w.\-]+)\s*\/>/', "@include('livewire.$1')", $v)));
if (! function_exists('site_name')) { function site_name() { return 'Central Executive Transfers'; } }
$f = new Illuminate\View\FileViewFinder(app('files'), [$dir]);
$factory = new Illuminate\View\Factory(app('view.engine.resolver'), $f, app('events'));
$factory->setContainer(app());
$factory->share('__env', $factory);
$factory->share('errors', new Illuminate\Support\ViewErrorBag);
app()->instance('view', $factory);
app()->instance(Illuminate\Contracts\View\Factory::class, $factory);
$blade->anonymousComponentNamespace('frontend.layouts', 'frontend');
if ($route) { $r = new Illuminate\Routing\Route('GET', '/'.$route, fn () => null); $r->name($route); request()->setRouteResolver(fn () => $r); $rt = app('router'); $prop = new ReflectionProperty($rt, 'current'); $prop->setValue($rt, $r); }
file_put_contents($out, $factory->make($view)->render());
echo "ok\n";
