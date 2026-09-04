<?php
declare(strict_types=1);

/**
 * 前台路由
 */

use App\Controllers\Front\HomeController;
use App\Controllers\Front\PostController;
use App\Controllers\Front\PageController;
use App\Controllers\Front\CategoryController;
use App\Controllers\Front\TalkController;
use App\Controllers\Front\MusicController;
use App\Controllers\Front\ArchiveController;
use App\Controllers\Front\SearchController;
use App\Controllers\Front\FriendController;
use App\Controllers\Front\CommentController;
use App\Controllers\Front\AuthController;
use App\Controllers\Front\PasskeyController as FrontPasskeyController;
use App\Controllers\Front\CaptchaController;
use App\Middleware\CsrfMiddleware;
use App\Controllers\Front\FeedController;
use App\Controllers\Front\ActivityController;
use App\Controllers\Front\MailController;
use App\Controllers\Front\TelegramController;
use App\Controllers\Api\ActivityApiController;
use App\Middleware\ActivityApiAuthMiddleware;
use App\Middleware\AdminAuth;
// 首页
$router->get('/',                 [HomeController::class, 'index']);
$router->get('/home/feed',        [HomeController::class, 'feed']);

// 文章
$router->get('/posts',            [HomeController::class, 'posts']);
$router->get('/readers',          [HomeController::class, 'readers']);
$router->get('/post/{slug}.html', [PostController::class, 'show']);
$router->post('/post/{id}/like',  [PostController::class, 'like']);
$router->get('/post/{id}/comments', [PostController::class, 'comments']);

// 分类
$router->get('/category/{slug}/feed', [CategoryController::class, 'feed']);
$router->get('/category/{slug}',  [CategoryController::class, 'show']);

// 滔客
$router->get('/activity',         [ActivityController::class, 'index']);
$router->get('/talk',             [TalkController::class, 'index']);
$router->post('/talk/publish',    [TalkController::class, 'publish'], [AdminAuth::class]);
$router->get('/talk/weather',     [TalkController::class, 'weather'], [AdminAuth::class]);
$router->post('/talk/upload-image', [TalkController::class, 'uploadImage'], [AdminAuth::class]);
$router->post('/talk/{id}/like',  [TalkController::class, 'like']);

// 音乐
$router->get('/music',            [MusicController::class, 'index']);
$router->get('/music/lyrics/meting', [MusicController::class, 'metingLyrics']);
$router->get('/music/lyrics/fetch', [MusicController::class, 'fetchLyrics']);
$router->post('/music/{id}/like', [MusicController::class, 'like']);
$router->post('/music/{id}/play', [MusicController::class, 'play']);

// 归档
$router->get('/archives',         [ArchiveController::class, 'index']);

// 搜索
$router->get('/search',           [SearchController::class, 'index']);

// 友链页
$router->get('/links',            [FriendController::class, 'links']);
$router->get('/subscribe',        [FriendController::class, 'subscribe']);
$router->post('/links/apply',     [FriendController::class, 'apply']);
$router->post('/links/modify',    [FriendController::class, 'modify']);

// 前台读者注册 / 邮箱验证 / Passkey 绑定（role=reader，不能进后台）
$router->post('/auth/register',              [AuthController::class, 'register'], [CsrfMiddleware::class]);
$router->get('/auth/verify',                 [AuthController::class, 'verify']);
$router->post('/auth/resend-verify',         [AuthController::class, 'resendVerify'], [CsrfMiddleware::class]);
$router->get('/auth/passkey/register-options', [FrontPasskeyController::class, 'registerOptions']);
$router->post('/auth/passkey/register',      [FrontPasskeyController::class, 'register'], [CsrfMiddleware::class]);

// 评论提交
$router->post('/comment/submit',  [CommentController::class, 'submit']);
// 身份表单验证码校验:通过后该邮箱进白名单,之后免验证码
$router->post('/comment/verify-identity', [CommentController::class, 'verifyIdentity']);

// 访客身份统计（按邮箱查评论数,供侧边身份卡）
$router->get('/api/visitor/stats', [CommentController::class, 'stats']);

// 评论验证码图片
$router->get('/captcha',          [CaptchaController::class, 'image']);

// RSS（/rss.xml 为正式地址,旧 /feed 301 重定向）
$router->get('/rss.xml',          [FeedController::class, 'feed']);
$router->get('/feed',             [FeedController::class, 'feedRedirect']);

// 邮件退订
$router->get('/mail/unsubscribe', [MailController::class, 'unsubscribe']);

// llms.txt（AI / 大模型收录索引）
$router->get('/llms.txt',         [FeedController::class, 'llms']);

// Telegram Bot Webhook: use X-Telegram-Bot-Api-Secret-Token or /telegram/webhook/{TELEGRAM_WEBHOOK_SECRET}.
$router->post('/telegram/webhook', [TelegramController::class, 'webhook']);
$router->post('/telegram/webhook/{secret}', [TelegramController::class, 'webhook']);

$router->get('/api/v1/activity/feed', [ActivityApiController::class, 'feed'], [ActivityApiAuthMiddleware::class]);
$router->get('/api/v1/activity/summary', [ActivityApiController::class, 'summary'], [ActivityApiAuthMiddleware::class]);
$router->get('/api/v1/activity/stats/today', [ActivityApiController::class, 'today'], [ActivityApiAuthMiddleware::class]);
$router->get('/api/v1/activity/stats/{date}', [ActivityApiController::class, 'stat'], [ActivityApiAuthMiddleware::class]);

// 插件前台路由:必须在下面的 catch-all 短链接之前注册,否则会被 /{slug} 抢先匹配。
\App\Services\Plugins\Registry::applyRoutes($router, 'web');

// 自定义页面短链接,必须放在最后,避免覆盖上面的固定路由。
$router->get('/{p1}/{p2}/{p3}/{p4}/{p5}/{p6}', [PostController::class, 'show']);
$router->get('/{p1}/{p2}/{p3}/{p4}/{p5}',      [PostController::class, 'show']);
$router->get('/{p1}/{p2}/{p3}/{p4}',           [PostController::class, 'show']);
$router->get('/{p1}/{p2}/{p3}',                [PostController::class, 'show']);
$router->get('/{category}/{slug}', [PostController::class, 'show']);
$router->get('/{slug}',           [PageController::class, 'show']);
