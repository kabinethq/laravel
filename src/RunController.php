<?php

namespace Kabinet\Laravel;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The runs of queued actions, which the client polls. Another user's run is "not found", like a record outside the scope. */
final class RunController
{
    public function show(Request $request, string $run): Run
    {
        Str::isUuid($run) || abort(404);

        return Run::whereKey($run)->where('user_id', (string) $request->user()->getAuthIdentifier())->first() ?? abort(404);
    }

    /** A completed run's file, such as an export's, as a download: its owner's only, as the run is. */
    public function file(Request $request, string $run): StreamedResponse
    {
        $run = $this->show($request, $run);
        $run->status === Run::COMPLETED && $run->file !== null || abort(404);

        return Routes::download($run->file);
    }
}
