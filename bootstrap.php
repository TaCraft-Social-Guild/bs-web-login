<?php

use App\Models\User;
use App\Services\Hook;
use Blessing\Filter;
use TcsLauncherLogin\LauncherLinks;

return function (Filter $filter) {
    // 从启动器跳过来时登录页地址会带 tcs_launcher=1。
    // 用户自己打开登录页时，把上次没走完的启动器登录上下文清掉。
    $filter->add('auth_page_rows:login', function (array $rows) {
        if (request()->input('tcs_launcher') !== '1') {
            session()->forget(['tcs_launcher_callback', 'tcs_launcher_state']);

            // 老会话里可能还留着上次没走完的启动器跳转地址，清掉它，
            // 免得普通邮箱登录完又被带回启动器页面。
            $redirect = session('last_requested_path');
            if (is_string($redirect) && str_contains($redirect, '/tcs-launcher/login')) {
                session()->forget('last_requested_path');
            }
        }

        return $rows;
    });

    // 第三方账号（QQ / 微软 / GitHub）都没有本地密码，
    // 给这类账号在个人中心首页加一张「下载专属启动器」的提示卡。
    $filter->add('grid:user.index', function (array $grid) {
        $user = auth()->user();

        if (! $user instanceof User || (string) $user->password !== '') {
            return $grid;
        }

        $widget = 'TcsLauncherLogin::launcher-notice';

        // 防止和别的插件放过的卡片重复。
        foreach ($grid['widgets'] ?? [] as $row) {
            foreach ((array) $row as $col) {
                if (in_array($widget, (array) $col, true)) {
                    return $grid;
                }
            }
        }

        // 按钮列表在这里读好，卡片渲染时直接用。
        view()->share('tcs_launcher_links', LauncherLinks::all());

        $grid['layout'][] = ['md-12'];
        $grid['widgets'][] = [[$widget]];

        return $grid;
    });

    // 启动器打开登录页，以及登录完跳回来，都走这组路由。
    Hook::addRoute(function () {
        Route::middleware(['web'])
            ->namespace('TcsLauncherLogin\\Controllers')
            ->group(__DIR__.'/routes.php');
    });

    // 后台配置页，用来填启动器的下载地址。
    Hook::addRoute(function () {
        Route::prefix('admin/tcs-launcher-login')
            ->namespace('TcsLauncherLogin\\Controllers')
            ->middleware(['web', 'auth', 'role:admin'])
            ->group(function () {
                Route::any('', 'AdminController@config');
            });
    });

    try {
        Hook::addMenuItem('admin', 1, [
            'title' => 'TcsLauncherLogin::general.config-title',
            'link' => '/admin/tcs-launcher-login',
            'icon' => 'fa-download',
        ]);
    } catch (\Throwable $e) {
        report($e);
    }
};
