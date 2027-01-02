<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\Assistant\Knowledge;

final class KnowledgeController extends BaseController
{
    public function index()
    {
        try {
            $docs = (new Knowledge())->request('GET', 'documents');
        } catch (\Throwable) {
            $docs = null;
        }

        return view('assistant/knowledge', compact('docs'));
    }

    public function save()
    {
        $file = $this->request->getFile('document');
        $redirect = redirect()->to('admin/knowledge');
        if (!$this->validate([
            'title' => 'required|max_length[100]',
            'category' => 'required|max_length[50]',
            'role' => 'required|in_list[patient,staff]',
            'key' => 'permit_empty|regex_match[/^[a-f0-9]{32}$/D]',
            'document' => 'uploaded[document]|max_size[document,2048]|ext_in[document,md,txt,pdf,docx]',
        ])) {
            return $redirect->with('error', 'Check the required fields, file format and 2 MB size limit.');
        }
        try {
            (new Knowledge())->request('POST', 'documents', [
                'key' => $this->request->getPost('key') ?: null,
                'title' => trim($this->request->getPost('title')),
                'category' => trim($this->request->getPost('category')),
                'role' => $this->request->getPost('role'),
                'ext' => strtolower($file->getClientExtension()),
                'data' => base64_encode(file_get_contents($file->getTempName())),
            ]);
        } catch (\Throwable $e) {
            return $redirect->with('error', $e->getCode() === 409 ? 'This file is already in the library.' : 'Upload failed. Check the library and try again.');
        }

        return $redirect->with('success', 'Queued for indexing. Refresh to check progress.');
    }

    public function delete(string $key)
    {
        $redirect = redirect()->to('admin/knowledge');
        if (!preg_match('/^[a-f0-9]{32}$/D', $key)) {
            return $redirect->with('error', 'Invalid document.');
        }
        try {
            (new Knowledge())->request('DELETE', 'documents/' . $key);
        } catch (\Throwable) {
            return $redirect->with('error', 'Could not delete document.');
        }

        return $redirect->with('success', 'Document removed.');
    }
}
