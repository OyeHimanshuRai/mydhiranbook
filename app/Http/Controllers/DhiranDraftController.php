<?php

namespace App\Http\Controllers;

use App\Services\Dhiran\FormDrafts;
use Illuminate\Http\Request;

class DhiranDraftController extends Controller
{
    public function show(Request $request, string $form)
    {
        return response()->json(FormDrafts::read($request->user(), $form))->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, string $form)
    {
        abort_if(strlen($request->getContent()) > 102400, 413);
        $input = $request->validate([
            'generation' => 'required|uuid',
            'fields' => 'present|array|max:500', 'fields.*' => 'array:n,v,c',
            'fields.*.n' => 'required|string|max:100', 'fields.*.v' => 'present|nullable|string|max:2000',
            'fields.*.c' => 'sometimes|boolean',
        ]);
        $fields = array_values(array_filter($input['fields'], fn ($field) => FormDrafts::allows($form, $field['n'])));
        // Empty strings are converted to null by Laravel; return exactly the strings expected by form controls.
        $fields = array_map(fn ($f) => array_replace($f, ['v' => $f['v'] ?? '']), $fields);
        $draft = FormDrafts::save($request->user(), $form, $input['generation'], $fields);

        return response()->json(['draft' => $draft])->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, string $form)
    {
        $input = $request->validate(['generation' => 'required|uuid']);
        $generation = FormDrafts::forget($request->user(), $form, $input['generation']);

        return response()->json(['generation' => $generation])->header('Cache-Control', 'no-store');
    }
}
