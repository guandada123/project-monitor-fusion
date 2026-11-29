<?php

namespace App\Providers;

use App\Services\SlowQueryMonitor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // SQL 慢查询监控（>= 500ms 记录日志，>= 1000ms 推送飞书）
        //
        // 🔴 2026-11-29 修（PMF CI run 46178850032 真因）：
        //    测试环境不挂 DB::listen 持久化。
        //    链条：测试进程同样 boot 本 provider → DB::listen 生效 →
        //    `migrate:fresh` 建出 slow_queries 表之后的迁移/种子语句若 >=500ms，
        //    会被 handle() 落库；而 RefreshDatabase 只回滚**每个用例**的写入，
        //    不回滚第一次 migrate 阶段的写入 → 测试库开局就多出 N 条残留，
        //    SlowQueryMonitorTest 的「创建 5 条 → 期望 5 条」等断言整体偏 N（今天 N=1，4 个用例红）。
        //    监控要观测的是**生产行为**，不是被测代码/迁移自身；
        //    2026-11-01 的 tableReady() 只兜住「表还没建出来」，兜不住「表已存在之后的迁移写入」。
        if (! $this->app->environment('testing')) {
            SlowQueryMonitor::boot();
        }

        // API 速率限制
        RateLimiter::for('api', function (Request $request) {
            $limit = $request->user() ? 300 : 60;

            return Limit::perMinute($limit)
                ->by($request->user()?->id ?: $request->ip())
                ->response(function () {
                    return response()->json([
                        'success' => false,
                        'message' => '请求过于频繁，请稍后再试',
                        'errors' => [],
                    ], 429);
                });
        });
    }
}
