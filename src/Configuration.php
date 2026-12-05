<?php

namespace TcsLauncherLogin;

use App\Services\OptionForm;
use Option;

/// 后台设置项：首页提示卡里要显示哪些启动器下载按钮。
class Configuration
{
    public function render()
    {
        $form = Option::form('tcs_launcher_login', trans('TcsLauncherLogin::general.config-title'), function (OptionForm $form) {
            $form->textarea(LauncherLinks::LINKS_OPTION, trans('TcsLauncherLogin::general.launcher-list'))
                ->hint(trans('TcsLauncherLogin::general.launcher-list-hint'))
                ->rows(6);
        })->handle();

        // 保存后清掉选项缓存，让首页立刻拿到新列表。
        if (request()->isMethod('post')) {
            @unlink(storage_path('options.php'));
        }

        return view('TcsLauncherLogin::config', ['form' => $form]);
    }
}
