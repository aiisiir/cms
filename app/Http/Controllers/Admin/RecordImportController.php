<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Module, Page};
use App\Services\{ImportException, RecordImporter};
use Illuminate\Http\{JsonResponse, Request};

/** Quick data entry from the layout screen: a JSON of records (+ a zip of their files) into one module. See App\Services\RecordImporter. */
class RecordImportController extends Controller
{
    public function store(Request $request, Module $module, RecordImporter $importer): JsonResponse
    {
        $request->validate(['page_id' => ['required', 'integer', 'exists:pages,id'], 'json' => ['required', 'string'], 'zip' => ['nullable', 'file', 'extensions:zip', 'mimetypes:application/zip,application/x-zip-compressed']]);
        $page = Page::findOrFail($request->integer('page_id')); // the records take the language of the page they are entered from

        try {
            $done = $importer->import($module, $page->language, (string) $request->input('json'), $request->file('zip'));
        } catch (ImportException $e) {
            return response()->json(['errors' => $e->errors], 422);
        }

        return response()->json(['message' => "{$done['count']} رکورد ساخته شد.", 'warnings' => $done['warnings']]);
    }
}
