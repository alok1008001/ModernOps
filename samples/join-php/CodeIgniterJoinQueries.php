<?php

class CodeIgniterJoinQueries
{
    public function getApplications()
    {
        return $this->db
            ->from('applications a')
            ->join(
                'candidates c',
                'a.candidate_id = c.id',
                'left'
            )
            ->get();
    }

    public function getRoles()
    {
        return $this->db
            ->table('users u')
            ->join(
                'roles r',
                'u.role_id = r.id',
                'inner'
            )
            ->get();
    }

    public function unrelatedJoin($collection)
    {
        return $collection->join(',');
    }
}
