<?php

use App\Services\Hook;

// 只挂一条路由：启动器打开登录页，以及登录完跳回来都走它。
return function () {
    Hook::addRoute(function () {
        Route::middleware(['web'])
            ->namespace('TcsLauncherLogin\\Controllers')
            ->group(__DIR__.'/routes.php');
    });
};
