<?php
namespace App\Services;

use App\Models\PurchaseMedicine;
use App\Models\Pharmacy;
use App\Models\User;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MedicinePrescriptionAccess
{
    public static function apiUrl(PurchaseMedicine $order): string
    {
        return PrivatePrescriptionStorage::isPrivateFilename($order->pdf)
            ? url('api/medical-files/medicine-orders/'.$order->id.'/prescription') : '';
    }

    public function download(User $user,int $orderId): BinaryFileResponse
    {
        $order = PurchaseMedicine::query()->select(['id','user_id','pharmacy_id','pdf'])->findOrFail($orderId);
        $patient = (int) $order->user_id === (int) $user->id;
        $pharmacy = ! $patient && (int) $user->status === 1 && $user->hasRole('pharmacy')
            && Pharmacy::whereKey($order->pharmacy_id)->where('user_id',$user->id)->where('status',1)->exists();
        abort_unless($patient || $pharmacy,404);
        $name = $order->pdf;
        abort_unless(PrivatePrescriptionStorage::isPrivateFilename($name),404);
        $root = realpath(storage_path('app'));
        $public = realpath(public_path());
        $folder = storage_path('app/private/medical/prescriptions');
        $base = realpath($folder);
        $file = $folder.DIRECTORY_SEPARATOR.$name;
        $full = realpath($file);
        abort_unless($root !== false && $public !== false && $base !== false && $full !== false
            && str_starts_with($base,$root.DIRECTORY_SEPARATOR)
            && $base !== $public && ! str_starts_with($base,$public.DIRECTORY_SEPARATOR)
            && str_starts_with($full,$base.DIRECTORY_SEPARATOR)
            && ! is_link($file) && is_file($full),404);
        return response()->download($full,'care360-medicine-prescription.pdf',[
            'Content-Type'=>'application/pdf','Cache-Control'=>'private, no-store, max-age=0',
            'Pragma'=>'no-cache','X-Content-Type-Options'=>'nosniff','X-Robots-Tag'=>'noindex, nofollow',
        ]);
    }
}
