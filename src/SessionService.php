<?php

namespace TcsLauncherLogin;

use App\Models\Player;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Ramsey\Uuid\Uuid;
use Yggdrasil\Models\Profile;
use Yggdrasil\Models\Token;

/// 给已经在网页上登录的用户签发一套 Yggdrasil 凭据。
///
/// 令牌的格式和 yggdrasil-api 自己签发的一模一样：同样的 JWT 声明、
/// 同样的缓存键。这样启动器拿到后，后续的 validate、refresh 和
/// 加入服务器都能被 yggdrasil-api 认出来，不用再输一次密码。
class SessionService
{
    public static function issue(User $user, Player $player): array
    {
        $email = $user->email;
        $profileId = Profile::getUuidFromName($player->name);
        $clientToken = Uuid::uuid4()->getHex()->toString();
        // yggdrasil-api 校验令牌时用的是原始邮箱，这里必须保持一致，
        // 否则邮箱里带大写字母时令牌会被判定为无效。
        $userUuid = Uuid::uuid5(Uuid::NAMESPACE_DNS, $email)->getHex()->toString();

        $jwtConfig = Configuration::forSymmetricSigner(
            new Sha256(),
            InMemory::plainText(config('jwt.secret', ''))
        );

        $builder = $jwtConfig->builder()
            ->relatedTo($userUuid)
            ->withClaim('yggt', Uuid::uuid4()->getHex()->toString())
            ->withClaim('spr', $profileId);

        $now = CarbonImmutable::now();
        $accessToken = (string) $builder->issuedBy('Yggdrasil-Auth')
            ->expiresAt($now->addSeconds((int) option('ygg_token_expire_1')))
            ->issuedAt($now)
            ->getToken($jwtConfig->signer(), $jwtConfig->signingKey())
            ->toString();

        $token = new Token($clientToken);
        $token->owner = $email;
        $token->profileId = $profileId;
        $token->accessToken = $accessToken;

        // 缓存键和 yggdrasil-api 保持一致，刷新和校验时才找得到令牌。
        $identification = strtolower($email);
        Cache::put("yggdrasil-token-$accessToken", $token, option('ygg_token_expire_2'));

        $tokens = Arr::wrap(Cache::get("yggdrasil-id-$identification"));
        $limit = (int) option('ygg_tokens_limit', 10);
        if (count($tokens) >= $limit) {
            $expired = array_shift($tokens);
            if ($expired) {
                Cache::forget('yggdrasil-token-'.$expired->accessToken);
            }
        }
        $tokens[] = $token;
        Cache::put("yggdrasil-id-$identification", $tokens);

        return [
            'accessToken' => $accessToken,
            'clientToken' => $clientToken,
            'uuid' => $profileId,
            'name' => $player->name,
        ];
    }
}
