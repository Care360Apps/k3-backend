<?php
namespace App\Http\Controllers;
use App\Services\MedicinePrescriptionAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MedicinePrescriptionController extends Controller
{
    public function api(Request $request,int $orderId): BinaryFileResponse
    {
        $user=$request->user('api'); abort_unless($user,401);
        return (new MedicinePrescriptionAccess())->download($user,$orderId);
    }
    public function web(Request $request,int $orderId): BinaryFileResponse
    {
        $user=$request->user(); abort_unless($user,401);
        return (new MedicinePrescriptionAccess())->download($user,$orderId);
    }
}
