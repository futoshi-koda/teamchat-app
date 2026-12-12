<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * チャンネル（実装単位2「チャンネル」で作り込む）。
 *
 * いまはログイン後の行き先（SC-03）を用意するためだけの仮の中身。
 */
class ChannelController extends Controller
{
    public function index(): View
    {
        return view('channels.index');
    }
}
