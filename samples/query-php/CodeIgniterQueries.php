<?php

class CodeIgniterQueries
{
    public function getEmployees()
    {
        return $this->db->get('employees');
    }

    public function updateDepartments()
    {
        return $this->db->update('departments', []);
    }

    public function getProjects()
    {
        return $this->db->table('projects')->get();
    }

    public function getTasks()
    {
        return $this->db->query('SELECT * FROM tasks');
    }
}
