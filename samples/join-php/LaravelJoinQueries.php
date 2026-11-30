<?php

use Illuminate\Support\Facades\DB;

class LaravelJoinQueries
{
    public function getEmployees()
    {
        return DB::table('employees as e')
            ->join(
                'departments as d',
                'e.department_id',
                '=',
                'd.id'
            )
            ->get();
    }

    public function getProjects()
    {
        return DB::table('projects')
            ->leftJoin(
                'tasks',
                'projects.id',
                '=',
                'tasks.project_id'
            )
            ->get();
    }
}
