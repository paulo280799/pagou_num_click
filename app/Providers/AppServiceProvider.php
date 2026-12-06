<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Support\TenantContext::class);

        $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
        $this->app->register(TelescopeServiceProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // APP_URL https => links e assets sempre https, mesmo quando o proxy (túnel local, load balancer) não é confiável
        // no TrustProxies e o Laravel enxergaria a requisição como http (conteúdo misto quebra o Alpine/Livewire)
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');

            // links assinados (convite) são gerados em https; se o proxy não é confiável o Laravel valida a
            // assinatura contra http e responde 403 — alinhamos o esquema da requisição ao do APP_URL
            if (! $this->app->runningInConsole()) {
                // a porta junto: https com porta 80 faz o Laravel montar o host como `dominio:80` e quebra URLs/assinaturas
                $this->app['request']->server->set('HTTPS', 'on');
                $this->app['request']->server->set('SERVER_PORT', 443);
            }
        }
    }
}
