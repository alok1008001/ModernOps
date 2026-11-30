<?php

namespace Sample\Controllers;

class ApplicationController
{
    public function create()
    {
        $email = $this->request->getPost('email');

        $resume = $this->request->getFile('resume');

        $this->validate([
            'email' => 'required|valid_email',
        ]);

        return $this->response
            ->setStatusCode(201)
            ->setJSON([
                'success' => true,
                'application_id' => 1,
            ]);
    }
}
