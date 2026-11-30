<?php

namespace Sample\CodeIgniter\Controllers;

class ApplicationController
{
    public function create()
    {
        $name = $this->request->getPost('name');

        $email = $this->request->getPost('email');

        $resume = $this->request->getFile('resume');

        $this->validate([
            'name' => 'required',
            'email' => 'required|valid_email',
        ]);

        return $this->response
            ->setStatusCode(201)
            ->setJSON([
                'success' => true,
                'application_id' => 100,
            ]);
    }

    public function search()
    {
        $keyword = $this->request->getGet('keyword');

        return $this->response->setJSON([
            'results' => [],
        ]);
    }

    public function loginRequired()
    {
        return redirect()->to('/login');
    }
}
