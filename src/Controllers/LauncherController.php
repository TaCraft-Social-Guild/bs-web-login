<?php

namespace TcsLauncherLogin\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use TcsLauncherLogin\SessionService;

class LauncherController extends Controller
{
    /// 启动器第一次跳过来时地址上带 callback 和 state。
    /// 没登录就先记下来送到皮肤站登录页，登录成功后会回到这里，
    /// 那时候再签发凭据、跳回启动器的本机端口。
    public function login(Request $request)
    {
        // 从启动器跳进来（或者登录成功后跳回来）都是 GET，地址上带着回调和 state。
        // 这一步重新以地址参数为准，顺便校验，保证再次登录时不会沿用上一次的旧值。
        if ($request->isMethod('get') && ($request->filled('callback') || $request->filled('state'))) {
            $callback = $request->input('callback');
            $state = $request->input('state');

            if (!$this->isLocalCallback($callback)) {
                return $this->error('回调地址无效，只允许跳回本机地址。');
            }

            if (!is_string($state) || !preg_match('/^[A-Za-z0-9_-]{8,128}$/', $state)) {
                return $this->error('state 参数无效，请从启动器重新发起登录。');
            }

            session([
                'tcs_launcher_callback' => $callback,
                'tcs_launcher_state' => $state,
            ]);

            if (!Auth::check()) {
                // BS 登录成功后会读这个地址跳回来。
                // 带上标记，登录页就知道这次是启动器发起的，不要清掉它。
                session(['last_requested_path' => $request->fullUrl()]);

                return redirect()->to(route('auth.login').'?tcs_launcher=1');
            }
        } elseif ($request->isMethod('get') && !Auth::check()) {
            // 手动打开这个地址、又没有启动器参数时，不应当沿用旧的登录上下文。
            session()->forget(['tcs_launcher_callback', 'tcs_launcher_state']);
        }

        // 提交角色是 POST，只认会话里定下来的值，不接受地址上的参数改写。
        $callback = session('tcs_launcher_callback');
        $state = session('tcs_launcher_state');

        if (!$this->isLocalCallback($callback)) {
            return $this->error('回调地址无效，只允许跳回本机地址。');
        }

        if (!is_string($state) || !preg_match('/^[A-Za-z0-9_-]{8,128}$/', $state)) {
            return $this->error('state 参数无效，请从启动器重新发起登录。');
        }

        if (!Auth::check()) {
            return redirect()->route('auth.login');
        }

        /** @var User $user */
        $user = Auth::user();

        if ($user->permission === User::BANNED) {
            Auth::logout();
            return $this->error('这个账号已经被封禁，无法登录。');
        }

        if (option('require_verification') && !$user->verified) {
            return $this->error('请先验证邮箱，再使用启动器登录。');
        }

        if (!class_exists(\Yggdrasil\Models\Token::class) || !class_exists(\Yggdrasil\Models\Profile::class)) {
            return $this->error('服务器上没有启用 Yggdrasil API 插件，无法签发登录凭据。');
        }

        $players = $user->players;
        if ($players->isEmpty()) {
            return $this->error('当前账号未创建玩家角色，请先在皮肤站创建角色后重新登录。');
        }

        // 选角色会签发令牌，只接受 POST，并且表单里必须带回同一个 state。
        if ($request->isMethod('post')) {
            $postedState = $request->input('state');
            if (!is_string($postedState) || !hash_equals($state, $postedState)) {
                return $this->error('state 校验失败，请从启动器重新发起登录。');
            }

            $playerName = $request->input('player');
            $player = $players->firstWhere('name', $playerName);
            if (!$player) {
                return $this->error('所选角色不属于当前账号。');
            }

            return $this->finish($user, $player, $callback, $state);
        }

        // 只有一个角色就不用多问一次了，直接完成登录。
        if ($players->count() === 1) {
            return $this->finish($user, $players->first(), $callback, $state);
        }

        return view('TcsLauncherLogin::login', [
            'players' => $players,
            'state' => $state,
        ]);
    }

    /// 用一个自动提交的表单把令牌交给启动器。
    ///
    /// 表单是 POST，令牌放在请求体里，不会写到地址栏、浏览器历史或者访问日志里。
    private function finish(User $user, $player, string $callback, string $state)
    {
        try {
            $issued = SessionService::issue($user, $player);
        } catch (\Throwable $e) {
            report($e);
            return $this->error('签发登录凭据失败，请联系站点管理员。');
        }

        session()->forget([
            'tcs_launcher_callback',
            'tcs_launcher_state',
            'last_requested_path',
        ]);

        $fields = [
            'state' => $state,
            'accessToken' => $issued['accessToken'],
            'clientToken' => $issued['clientToken'],
            'uuid' => $issued['uuid'],
            'name' => $issued['name'],
            'username' => $player->name,
            'server' => url('api/yggdrasil'),
        ];

        return $this->submitToLauncher($callback, $fields);
    }

    /// 把结果交给启动器。令牌和失败原因都放在 POST 请求体里，
    /// 不写进地址栏、浏览器历史或者访问日志。
    private function submitToLauncher(string $callback, array $fields)
    {
        $inputs = '';
        foreach ($fields as $name => $value) {
            $inputs .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
        }

        $html = '<!DOCTYPE html><html><head><meta charset="utf-8">'
            . '<meta name="referrer" content="no-referrer"><title>HMCL</title></head>'
            . '<body><form id="launcher-login" method="post" action="' . e($callback) . '">'
            . $inputs . '</form>'
            . '<p>正在返回启动器…</p>'
            . '<script>document.getElementById("launcher-login").submit();</script>'
            . '</body></html>';

        return response($html)->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /// 回调地址只允许本机的 http 端口，防止令牌被带到别的站点。
    private function isLocalCallback($url): bool
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        if (parse_url($url, PHP_URL_SCHEME) !== 'http') {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    }

    private function error(string $message)
    {
        // 能确认这次是启动器发起的登录，就把失败原因也送回去，
        // 这样 HMCL 可以直接弹出提示，而不是一直等一个不会来的令牌。
        $callback = session('tcs_launcher_callback');
        $state = session('tcs_launcher_state');

        if ($this->isLocalCallback($callback)
            && is_string($state)
            && preg_match('/^[A-Za-z0-9_-]{8,128}$/', $state)) {
            session()->forget([
                'tcs_launcher_callback',
                'tcs_launcher_state',
                'last_requested_path',
            ]);

            return $this->submitToLauncher($callback, [
                'state' => $state,
                'error' => 'login_failed',
                'error_description' => $message,
            ]);
        }

        return view('TcsLauncherLogin::error', ['message' => $message]);
    }
}
