<?php

namespace TcsLauncherLogin\Controllers;

use Illuminate\Routing\Controller;
use TcsLauncherLogin\Configuration;

/// 后台设置页：配置首页提示卡的启动器下载地址。
class AdminController extends Controller
{
    public function config()
    {
        return (new Configuration())->render();
    }
}
