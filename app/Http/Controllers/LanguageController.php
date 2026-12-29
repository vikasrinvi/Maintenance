<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/** Hindi or English. Kept with the user, and in a cookie for the login page. */
class LanguageController extends Controller
{
    public function __invoke(Request $request)
    {
        $language = $request->validate(['language' => 'required|in:en,hi'])['language'];
        $request->user()?->forceFill(['language' => $language])->save();
        return back()->withCookie(cookie()->forever('language', $language));
    }
}
