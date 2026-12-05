<?php

// GET 用来打开登录页，POST 用来提交角色选择。
Route::get('tcs-launcher/login', 'LauncherController@login');
Route::post('tcs-launcher/login', 'LauncherController@login');
