<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthSession;

/**
 * 后台鉴权中间件
 */
final class AdminAuth
{
    public function handle(Request $request): bool
    {
        if (AuthSession::admin() === null) {
            Session::destroy();
            if ($request->isAjax()) {
                Response::json(['error' => 'Unauthorized'], 401);
            }
            Response::redirect('/?login=1');
        }
        return true;
    }
}
