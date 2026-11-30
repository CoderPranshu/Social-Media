<?php

require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TimeCapsuleController;
use App\Http\Controllers\TimeLikeController;
use App\Models\TimeCapsule;
use App\Models\TimeLike;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;

$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail ? " — {$detail}" : '') . "\n";
    }
}

DB::beginTransaction();

try {
    $users = User::take(3)->get();
    if ($users->count() < 2) {
        throw new \RuntimeException("Need at least 2 existing users in DB to run test.");
    }
    $u1 = $users[0];
    $u2 = $users[1];
    $u3 = $users->count() >= 3 ? $users[2] : $users[0];

    $capsuleCtrl = new TimeCapsuleController();
    $likeCtrl = new TimeLikeController();
    $dashCtrl = new DashboardController();

    $invokeTopDaily = (new ReflectionMethod($dashCtrl, 'topDailyPrediction'));
    $invokeTopDaily->setAccessible(true);
    $invokeTopMonthly = (new ReflectionMethod($dashCtrl, 'topMonthlyPrediction'));
    $invokeTopMonthly->setAccessible(true);

    $today = Carbon::today();
    $yesterday = Carbon::yesterday();
    $tomorrow = Carbon::tomorrow();
    $now = Carbon::now();

    // 1. Validation tests
    $valDailyFail = false;
    try {
        $req = Request::create('/posts', 'POST', [
            'post_content' => 'Missing target_date',
            'prediction_type' => 'daily',
        ]);
        $req->setUserResolver(fn() => $u1);
        $capsuleCtrl->store($req);
    } catch (ValidationException $e) {
        $valDailyFail = isset($e->errors()['target_date']);
    }
    check('Validation rejects daily prediction without target_date', $valDailyFail);

    $valMonthlyFail = false;
    try {
        $req = Request::create('/posts', 'POST', [
            'post_content' => 'Missing month/year',
            'prediction_type' => 'monthly',
        ]);
        $req->setUserResolver(fn() => $u1);
        $capsuleCtrl->store($req);
    } catch (ValidationException $e) {
        $valMonthlyFail = isset($e->errors()['target_month']) && isset($e->errors()['target_year']);
    }
    check('Validation rejects monthly prediction without target_month and target_year', $valMonthlyFail);

    // 2. Empty state check (far future date/year)
    $emptyDay = $invokeTopDaily->invoke($dashCtrl, Carbon::parse('2099-01-01'));
    $emptyMonth = $invokeTopMonthly->invoke($dashCtrl, 1, 2099);
    check('Empty state returns null when no daily predictions exist for date', $emptyDay === null);
    check('Empty state returns null when no monthly predictions exist for month/year', $emptyMonth === null);

    // Helper to create prediction via controller
    $createPred = function (User $user, array $payload) use ($capsuleCtrl) {
        $req = Request::create('/posts', 'POST', $payload);
        $req->setUserResolver(fn() => $user);
        $res = $capsuleCtrl->store($req);
        $data = $res->getData(true);
        return TimeCapsule::findOrFail($data['post']['id']);
    };

    // Helper to toggle like via controller
    $toggleLike = function (User $user, TimeCapsule $post) use ($likeCtrl) {
        $req = Request::create("/posts/{$post->id}/like", 'POST');
        $req->setUserResolver(fn() => $user);
        $likeCtrl->toggle($req, $post);
    };

    // 3. Daily predictions: multiple users + same user multiple predictions for today
    $d1 = $createPred($u1, [
        'post_content' => 'Daily Today U1 #1',
        'visibility' => 'public',
        'prediction_type' => 'daily',
        'target_date' => $today->toDateString(),
    ]);
    $d2 = $createPred($u1, [
        'post_content' => 'Daily Today U1 #2',
        'visibility' => 'public',
        'prediction_type' => 'daily',
        'target_date' => $today->toDateString(),
    ]);
    $d3 = $createPred($u2, [
        'post_content' => 'Daily Today U2 #1',
        'visibility' => 'public',
        'prediction_type' => 'daily',
        'target_date' => $today->toDateString(),
    ]);
    $dPast = $createPred($u1, [
        'post_content' => 'Daily Yesterday',
        'visibility' => 'public',
        'prediction_type' => 'daily',
        'target_date' => $yesterday->toDateString(),
    ]);
    $dFuture = $createPred($u2, [
        'post_content' => 'Daily Tomorrow',
        'visibility' => 'public',
        'prediction_type' => 'daily',
        'target_date' => $tomorrow->toDateString(),
    ]);
    $dPrivate = $createPred($u1, [
        'post_content' => 'Daily Today Private',
        'visibility' => 'only_me',
        'prediction_type' => 'daily',
        'target_date' => $today->toDateString(),
    ]);

    check('Same user & multiple users can create multiple daily predictions for same date', $d1->id !== $d2->id && $d2->id !== $d3->id);

    foreach ([$u1, $u2, $u3] as $lu) {
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $dPast->id]);
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $dFuture->id]);
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $dPrivate->id]);
    }
    $toggleLike($u1, $d1); // d1 = 1 like
    $toggleLike($u1, $d2); // d2 = 1 like
    $toggleLike($u2, $d2); // d2 = 2 likes

    $topDay = $invokeTopDaily->invoke($dashCtrl, $today);
    check('Daily ranking excludes past/future/private and picks highest-liked today prediction (d2)', $topDay !== null && $topDay['id'] === $d2->id && $topDay['likes_count'] === 2);

    // Tie-breaker test for Daily
    DB::table('time_capsules')->where('id', $d2->id)->update(['created_at' => $now->copy()->subMinutes(10)]);
    DB::table('time_capsules')->where('id', $d3->id)->update(['created_at' => $now->copy()->subMinutes(1)]);
    $toggleLike($u1, $d3);
    $toggleLike($u2, $d3); // d3 = 2 likes (tie with d2, newer)

    $topDayTie = $invokeTopDaily->invoke($dashCtrl, $today);
    check('Daily tie-breaker picks most recently published prediction (d3)', $topDayTie !== null && $topDayTie['id'] === $d3->id);

    // Dynamic like/unlike winner change
    $toggleLike($u1, $d3);
    $topDayAfterUnlike = $invokeTopDaily->invoke($dashCtrl, $today);
    check('Daily winner updates dynamically after unlike (d2 wins again)', $topDayAfterUnlike !== null && $topDayAfterUnlike['id'] === $d2->id);

    // 4. Monthly predictions
    $m1 = $createPred($u1, [
        'post_content' => 'Monthly Current U1 #1',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $now->month,
        'target_year' => $now->year,
    ]);
    $m2 = $createPred($u1, [
        'post_content' => 'Monthly Current U1 #2',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $now->month,
        'target_year' => $now->year,
    ]);
    $m3 = $createPred($u2, [
        'post_content' => 'Monthly Current U2 #1',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $now->month,
        'target_year' => $now->year,
    ]);

    $prevMonth = $now->copy()->subMonth();
    $nextMonth = $now->copy()->addMonth();
    $mPrev = $createPred($u1, [
        'post_content' => 'Monthly Prev Month',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $prevMonth->month,
        'target_year' => $prevMonth->year,
    ]);
    $mNext = $createPred($u2, [
        'post_content' => 'Monthly Next Month',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $nextMonth->month,
        'target_year' => $nextMonth->year,
    ]);
    $mDiffYear = $createPred($u2, [
        'post_content' => 'Monthly Same Month Last Year',
        'visibility' => 'public',
        'prediction_type' => 'monthly',
        'target_month' => $now->month,
        'target_year' => $now->year - 1,
    ]);

    check('Same user & multiple users can create multiple monthly predictions for same month/year', $m1->id !== $m2->id && $m2->id !== $m3->id);

    foreach ([$u1, $u2, $u3] as $lu) {
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $mPrev->id]);
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $mNext->id]);
        TimeLike::firstOrCreate(['user_id' => $lu->id, 'post_id' => $mDiffYear->id]);
    }
    $toggleLike($u1, $m1); // 1 like
    $toggleLike($u1, $m2); // 1 like
    $toggleLike($u2, $m2); // 2 likes

    $topMonth = $invokeTopMonthly->invoke($dashCtrl, $now->month, $now->year);
    check('Monthly ranking excludes prev/next month and diff year, picks highest-liked (m2)', $topMonth !== null && $topMonth['id'] === $m2->id && $topMonth['likes_count'] === 2);

    // Tie-breaker for Monthly
    DB::table('time_capsules')->where('id', $m2->id)->update(['created_at' => $now->copy()->subMinutes(10)]);
    DB::table('time_capsules')->where('id', $m3->id)->update(['created_at' => $now->copy()->subMinutes(1)]);
    $toggleLike($u1, $m3);
    $toggleLike($u2, $m3); // 2 likes, newer than m2

    $topMonthTie = $invokeTopMonthly->invoke($dashCtrl, $now->month, $now->year);
    check('Monthly tie-breaker picks most recently published prediction (m3)', $topMonthTie !== null && $topMonthTie['id'] === $m3->id);

    // Dynamic unlike for Monthly
    $toggleLike($u1, $m3);
    $topMonthAfterUnlike = $invokeTopMonthly->invoke($dashCtrl, $now->month, $now->year);
    check('Monthly winner updates dynamically after unlike (m2 wins again)', $topMonthAfterUnlike !== null && $topMonthAfterUnlike['id'] === $m2->id);

    // 5. Recent predictions feed still includes posts from all target dates/months
    $feedReq = Request::create('/feed', 'GET', ['per_page' => 50]);
    $feedReq->setUserResolver(fn() => $u1);
    $feedData = $capsuleCtrl->feed($feedReq)->getData(true);
    $feedIds = array_column($feedData['data'], 'id');
    check(
        'Recent predictions feed includes daily, monthly, past, and future predictions',
        in_array($d1->id, $feedIds) && in_array($dPast->id, $feedIds) && in_array($dFuture->id, $feedIds) && in_array($mPrev->id, $feedIds) && in_array($mNext->id, $feedIds)
    );

    // 6. Post detail show() returns Inertia response for Inertia requests and JSON for JSON API requests
    $inertiaReq = Request::create("/posts/{$d1->id}", 'GET');
    $inertiaReq->headers->set('X-Inertia', 'true');
    $inertiaReq->setUserResolver(fn() => $u1);
    $inertiaRes = $capsuleCtrl->show($inertiaReq, $d1);
    check('GET /posts/{post} with X-Inertia header returns Inertia Response', $inertiaRes instanceof InertiaResponse);

    $jsonReq = Request::create("/posts/{$d1->id}", 'GET');
    $jsonReq->headers->set('Accept', 'application/json');
    $jsonReq->setUserResolver(fn() => $u1);
    $jsonRes = $capsuleCtrl->show($jsonReq, $d1);
    check('GET /posts/{post} with Accept: application/json returns JsonResponse', $jsonRes instanceof \Illuminate\Http\JsonResponse);

    echo "\nSummary: {$passed} passed, {$failed} failed.\n";
} finally {
    DB::rollBack();
}

exit($failed > 0 ? 1 : 0);

