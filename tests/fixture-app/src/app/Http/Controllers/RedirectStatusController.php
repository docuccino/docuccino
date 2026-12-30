<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\Archiver;
use App\Http\Responses\LandingResponse;
use App\Http\Responses\SeeOtherResponse;
use App\Http\Responses\SignedOutResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

/**
 * Redirects sent with a status of their own, through every helper, the redirector, the factory, the
 * `Redirect` facade and `new`; beside each sent with the framework's 302, one through a helper handed the
 * status, and those whose status nothing can read. Only ever analysed, never dispatched.
 */
class RedirectStatusController extends Controller
{
    public function helper(): RedirectResponse
    {
        return redirect('/archive', 301);
    }

    public function to(): RedirectResponse
    {
        return redirect()->to('/archive', 301);
    }

    public function route(): RedirectResponse
    {
        return redirect()->route('archive.index', [], 308);
    }

    public function facade(): RedirectResponse
    {
        return Redirect::to('/archive', 301);
    }

    public function back(): RedirectResponse
    {
        return back(303);
    }

    public function toRoute(): RedirectResponse
    {
        return to_route('archive.index', [], 308);
    }

    public function factory(): RedirectResponse
    {
        return response()->redirectTo('/archive', 307);
    }

    public function constructed(): RedirectResponse
    {
        return new RedirectResponse('/archive', 301);
    }

    public function helperStatus(): RedirectResponse
    {
        return $this->moved(308);
    }

    public function plain(): RedirectResponse
    {
        return redirect('/archive');
    }

    public function plainTo(): RedirectResponse
    {
        return redirect()->to('/archive');
    }

    public function plainAway(): RedirectResponse
    {
        return redirect()->away('https://example.test');
    }

    public function plainRoute(): RedirectResponse
    {
        return redirect()->route('archive.index');
    }

    public function plainSigned(): RedirectResponse
    {
        return redirect()->signedRoute('archive.index');
    }

    public function plainAction(): RedirectResponse
    {
        return redirect()->action([self::class, 'plain']);
    }

    public function plainIntended(): RedirectResponse
    {
        return redirect()->intended('/archive');
    }

    public function plainRefresh(): RedirectResponse
    {
        return redirect()->refresh();
    }

    public function plainFacade(): RedirectResponse
    {
        return Redirect::to('/archive');
    }

    public function plainBack(): RedirectResponse
    {
        return back();
    }

    public function plainToRoute(): RedirectResponse
    {
        return to_route('archive.index');
    }

    public function plainFactory(): RedirectResponse
    {
        return response()->redirectTo('/archive');
    }

    public function plainConstructed(): RedirectResponse
    {
        return new RedirectResponse('/archive');
    }

    public function plainSubclass(): LandingResponse
    {
        return new LandingResponse('/archive');
    }

    public function restated(): SeeOtherResponse
    {
        return new SeeOtherResponse('/archive');
    }

    public function restatedAbove(): SignedOutResponse
    {
        return new SignedOutResponse('/archive', 301);
    }

    public function plainFlash(): RedirectResponse
    {
        return redirect('/archive')->with('status', 'Archived');
    }

    public function stated(): RedirectResponse
    {
        return redirect('/archive', 302);
    }

    public function spread(array $arguments): RedirectResponse
    {
        return redirect()->to('/archive', ...$arguments);
    }

    public function handed(Archiver $archiver): RedirectResponse
    {
        return $archiver->leave();
    }

    public function unread(Request $request): RedirectResponse
    {
        return redirect()->to('/archive', $request->integer('status'));
    }

    protected function moved(int $status): RedirectResponse
    {
        return redirect()->to('/archive', $status);
    }
}
