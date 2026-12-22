<?php

namespace App\Http\Controllers\Website;

use App\Services\AccountErasureService;
use App\Http\Controllers\PasswordResetController;
use App\Services\OtpService;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdmin\CustomController;
use App\Http\Controllers\UserApiController;
use App\Mail\SendMail;
use App\Models\Appointment;
use App\Models\Banner;
use App\Models\Blog;
use App\Models\Category;
use App\Models\Doctor;
use App\Models\DoctorSubscription;
use App\Models\Faviroute;
use App\Models\Hospital;
use App\Models\HospitalGallery;
use App\Models\Insurer;
use App\Models\Lab;
use App\Models\LabSettle;
use App\Models\LabWorkHours;
use App\Models\Language;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineChild;
use App\Models\Notification;
use App\Models\NotificationTemplate;
use App\Models\Offer;
use App\Models\Pathology;
use App\Models\PathologyCategory;
use App\Models\Pharmacy;
use App\Models\PharmacySettle;
use App\Models\PharmacyWorkingHour;
use App\Models\Prescription;
use App\Models\PurchaseMedicine;
use App\Models\Radiology;
use App\Models\RadiologyCategory;
use App\Models\Report;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Treatments;
use App\Models\User;
use App\Models\UserAddress;
use App\Models\WorkingHour;
use App\Services\MedicineOrderPricing;
use App\Services\MedicineStockGuard;
use App\Services\PharmacyCommission;
use App\Services\PaymentGatewayService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use OneSignal;

class WebsiteController extends Controller
{
    public function index()
    {
        if (env('DB_DATABASE') == '') {
            return view('first_page');
        }
        $doctors = Doctor::with(['category:id,name', 'expertise:id,name'])
            ->where([
                ['status', 1],
                ['is_approved', 1],
                ['is_filled', 1],
                ['subscription_status', 1],
            ])->orderBy('id')->limit(8)->get();
        $treatments = Treatments::whereStatus(1)->paginate(6);
        $setting = Setting::first();
        $blogs = Blog::where('status', 1)->orderByDesc('id')->limit(8)->get();

        return view('website.home', compact('doctors', 'treatments', 'setting', 'blogs'));
    }

    public function sign_up(Request $request)
    {
        $request->validate(
            [
                'name' => 'bail|required',
                'email' => 'bail|required|email|unique:users',
                'dob' => 'bail|required|before_or_equal:today|date_format:Y-m-d',
                'gender' => 'bail|required',
                'phone' => 'bail|required|numeric',
                'password' => 'bail|required|min:6',
            ]
        );
        $data = $request->all();
        $verification = Setting::first()->verification;
        $verify = $verification == 1 ? 0 : 1;
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($request->password),
            'verify' => $verify,
            'phone' => $data['phone'],
            'phone_code' => $data['phone_code'],
            'image' => 'defaultUser.png',
            'status' => 1,
            'dob' => $data['dob'],
            'gender' => $data['gender'],
        ]);
        Auth::loginUsingId($user->id);

        if ($user->verify) {
            return redirect('/');
        } else {
            Session::put('verified_user', $user);

            return redirect('send_otp');
        }
    }

    // Doctor Register
    public function doctorRegister(Request $request)
    {
        $request->validate([
            'doc_name' => 'bail|required|unique:doctor,name',
            'doc_email' => 'bail|required|email|unique:users,email',
            'doc_dob' => 'bail|required|before_or_equal:today|date_format:Y-m-d',
            'doc_gender' => 'bail|required',
            'doc_phone' => 'bail|required|numeric',
            'doc_password' => 'bail|required|min:6',
        ]);
        $data['name'] = $request->doc_name;
        $data['email'] = $request->doc_email;
        $data['phone'] = $request->doc_phone;
        $data['phone_code'] = $request->phone_code;
        $data['dob'] = $request->doc_dob;
        $data['gender'] = $request->doc_gender;
        $data['password'] = $request->doc_password;
        $user = (new CustomController)->doctorRegister($data);
        Auth::loginUsingId($user->id);
        if ($user->verify) {
            return redirect('doctor_home');
        } else {
            return redirect('doctor/send_otp/'.$user->id);
        }
    }

    public function sendOtp()
    {
        $user = Session::get('verified_user');
        if ($user == null) {
            return redirect('patient-login');
        }
        $user = (new CustomController)->sendOtp($user);
        Session::put('verified_user', $user);
        $status = '';
        $setting = Setting::first();
        if ($setting->using_msg == 1 && $setting->using_mail == 1) {
            $status = 'verification code sent in email and phone';
        }

        if ($status == '') {
            if ($setting->using_msg == 1 || $setting->using_mail == 1) {
                if ($setting->using_msg == 1) {
                    $status = 'verification code sent into phone';
                }
                if ($setting->using_mail == 1) {
                    $status = 'verification code sent into email';
                }
            }
        }

        return view('website.send_otp', compact('user', 'status'));
    }

    public function verify_user(Request $request)
    {
        $otp = OtpService::fromDigits($request->all());
        $user = Session::get('verified_user') ? User::find(Session::get('verified_user')->id) : null;
        if ($user) {
            if ((new OtpService)->verify($user, $otp)) {
                if (Auth::loginUsingId($user->id)) {
                    session()->forget('verified_user');
                    if (auth()->user()->hasRole('doctor')) {
                        return redirect('doctor_home');
                    }

                    return redirect('/');
                }
            } else {
                return redirect()->back()->withErrors(__('otp does not match'));
            }
        } else {
            return redirect()->back()->withErrors(__('Oops...user not found..!!'));
        }
    }

    public function doctor(Request $request)
    {
        $request->validate([
            'doc_lat' => ['nullable', 'required_with:doc_lang', 'numeric', 'between:-90,90'],
            'doc_lang' => ['nullable', 'required_with:doc_lat', 'numeric', 'between:-180,180'],
        ]);
        $setting = Setting::first();
        $currency = $setting->currency_symbol;
        $categories = Category::whereStatus(1)->get();
        $doctorQuery = Doctor::with(['treatment', 'category', 'expertise'])
            ->whereStatus(1)
            ->where('is_approved', 1)
            ->where('is_filled', 1)
            ->whereSubscriptionStatus(1);
        $data = $request->all();

        if (isset($data['doc_lat']) && isset($data['doc_lang']) && $data['doc_lang'] != '' && $data['doc_lat'] != '') {
            $radius = $setting->radius;
            $hospital = Hospital::whereStatus(1)->GetByDistance($data['doc_lat'], $data['doc_lang'], $radius)->pluck('id')->toArray();
            $doctorQuery = $doctorQuery->whereIn('hospital_id', $hospital);
        }
        if (isset($data['search_doctor']) && $data['search_doctor'] != '') {
            $doctorQuery = $doctorQuery->where('name', 'LIKE', '%'.$data['search_doctor'].'%');
        }
        if (isset($data['gender_type']) && $data['gender_type'] != '') {
            $doctorQuery = $doctorQuery->where('gender', $data['gender_type']);
        }
        if (isset($data['category'])) {
            $doctorQuery = $doctorQuery->whereIn('category_id', $data['category']);
        }
        if (isset($data['treatment_id'])) {
            $doctorQuery = $doctorQuery->where('treatment_id', $data['treatment_id']);
        }
        if (isset($data['sort_by']) && $data['sort_by'] != '') {
            $reqData = $request->all();
            switch ($reqData['sort_by']) {
                case 'rating':
                    $doctorQuery = $doctorQuery->orderByDesc(Review::selectRaw('COALESCE(AVG(rate), 0)')->whereColumn('review.doctor_id', 'doctor.id'));
                    break;
                case 'latest':
                    $doctorQuery = $doctorQuery->orderByDesc('id');
                    break;
                case 'popular':
                    $doctorQuery = $doctorQuery->where('is_popular', 1);
                    break;
            }
        }

        if (isset($data['from'])) {
            $doctors = $doctorQuery->get()->map(function ($doctor) {
                $doctor['is_fav'] = $this->checkFavourite($doctor['id']);
                $doctor->hospital = (new CustomController)->getHospital($doctor['id']);

                return $doctor;
            });
            $view = view('website.display_doctors', compact('doctors', 'currency', 'categories'))->render();

            return response()->json(['html' => $view, 'count' => count($doctors), 'meta' => $doctors, 'success' => true]);
        }

        $doctors = $doctorQuery->orderBy('id')->paginate(5);
        $doctors = $doctors->toArray();
        $doctorIds = array_column($doctors['data'], 'id');
        $favourites = auth()->check()
            ? Faviroute::where('user_id', auth()->id())->whereIn('doctor_id', $doctorIds)->pluck('doctor_id')->map(fn ($id) => (string) $id)->all()
            : [];
        $hospitalIds = collect($doctors['data'])->flatMap(fn ($doctor) => explode(',', (string) ($doctor['hospital_id'] ?? '')))
            ->map(fn ($id) => trim($id))->filter(fn ($id) => ctype_digit($id))->unique()->values();
        $hospitalsById = Hospital::whereStatus(1)->whereIn('id', $hospitalIds)->get(['id', 'name', 'address'])->keyBy('id');
        foreach ($doctors['data'] as &$doctor) {
            $doctor['is_fav'] = in_array((string) $doctor['id'], $favourites, true);
            $doctor['hospital'] = collect(explode(',', (string) ($doctor['hospital_id'] ?? '')))
                ->map(fn ($id) => $hospitalsById->get(trim($id)))->filter()->map(fn ($hospital) => $hospital->toArray())->values()->all();
        }
        unset($doctor);

        if ($request->ajax()) {
            $view = view('website.display_doctors', compact('doctors', 'currency', 'categories'))->render();

            return response()->json(['html' => $view, 'count' => count($doctors['data']), 'meta' => ['current_page' => $doctors['current_page'], 'last_page' => $doctors['last_page']], 'success' => true]);
        }

        return view('website.find_doctor', compact('doctors', 'currency', 'categories'));
    }

    public function addBookmark($doctor_id)
    {
        if (auth()->check()) {
            $user_id = auth()->user()->id;
            abort_unless(Doctor::whereStatus(1)->where('is_approved', 1)->where('is_filled', 1)->whereSubscriptionStatus(1)->whereKey($doctor_id)->exists(), 404);
            $faviroute = Faviroute::where([['user_id', $user_id], ['doctor_id', $doctor_id]])->first();
            if (! $faviroute) {
                $data = [];
                $data['user_id'] = $user_id;
                $data['doctor_id'] = $doctor_id;
                Faviroute::create($data);

                return response(['success' => true, 'saved' => true, 'msg' => __('Added to favorites..!!')]);
            } else {
                $faviroute->delete();

                return response(['success' => true, 'saved' => false, 'msg' => __('Removed from favorites..!!')]);
            }
        } else {
            return response(['success' => false, 'msg' => __('Login Required.')]);
        }
    }

    public function distance($lat1, $lang1, $lat2, $lang2)
    {
        $lat1 = $lat1;
        $lon1 = $lang1;
        $lat2 = $lat2;
        $lon2 = $lang2;
        $unit = 'K';
        if (($lat1 == $lat2) && ($lon1 == $lon2)) {
            $distance = 0;
        } else {
            $theta = $lon1 - $lon2;
            $dist = sin(deg2rad($lat1)) * sin(deg2rad($lat2)) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta));
            $dist = acos($dist);
            $dist = rad2deg($dist);
            $miles = $dist * 60 * 1.1515;
            $unit = strtoupper($unit);
            if ($unit == 'K') {
                $distance = $miles * 1.609344;
            } elseif ($unit == 'N') {
                $distance = $miles * 0.8684;
            } else {
                $distance = $miles;
            }
        }

        return $distance;
    }

    public function doctor_profile(Request $request, $id, $name)
    {
        $setting = Setting::first();
        $doctor = Doctor::with(['category', 'expertise'])->find($id);
        if (! $doctor || (int) ($doctor->status ?? 0) !== 1 || (int) ($doctor->is_approved ?? 0) !== 1) {
            abort(404);
        }
        $doctor->user = User::where('id', $doctor->user_id)->first();
        $doctor['is_fav'] = $this->checkFavourite($doctor['id']);
        $doctor->hospital = (new CustomController)->getHospital($id);
        $rating_one_pr = $this->calculateRate(1, $id);
        $rating_two_pr = $this->calculateRate(2, $id);
        $rating_three_pr = $this->calculateRate(3, $id);
        $rating_four_pr = $this->calculateRate(4, $id);
        $rating_five_pr = $this->calculateRate(5, $id);
        foreach ($doctor->hospital as $hospital) {
            $hospital->hospital_gallery = HospitalGallery::where('hospital_id', $hospital->id)->get();
        }
        $doctor->workHour = WorkingHour::where('doctor_id', $id)->get();
        $currency = Setting::first()->currency_symbol;
        $reviews = Review::where('doctor_id', $id)->with('user')->paginate(3);
        $today_timeslots = (new CustomController)->timeSlot($id, Carbon::today(env('timezone'))->format('Y-m-d'));
        $tomorrow_timeslots = (new CustomController)->timeSlot($id, Carbon::tomorrow()->format('Y-m-d'));
        $today_date[] = Carbon::now(env('timezone'))->format('M d, Y');
        $today_date[] = WorkingHour::where([['doctor_id', $id], ['day_index', Carbon::now(env('timezone'))->format('l')]])->first()->period_list;
        $today = WorkingHour::where([['doctor_id', $id], ['day_index', Carbon::now(env('timezone'))->format('l')]])->first()->status;
        $currently_open = 0;
        foreach (json_decode($today_date[1]) as $tDate) {
            if (Carbon::now(env('timezone'))->between(Carbon::parse($tDate->start_time), Carbon::parse($tDate->end_time))) {
                $currently_open = 1;
            }
        }
        if ($request->ajax()) {
            return response(['success' => true, 'data' => $doctor]);
        }

        return view('website.doctor_detail', compact('today', 'doctor', 'currency', 'reviews', 'today_timeslots', 'today_date', 'tomorrow_timeslots', 'rating_one_pr', 'rating_two_pr', 'rating_three_pr', 'rating_four_pr', 'rating_five_pr'));
    }

    public function test_report(Request $request)
    {
        $request->validate([
            'patient_name' => 'bail|required',
            'age' => 'bail|required|numeric',
            'phone_no' => 'bail|required|numeric|digits_between:6,12',
            'gender' => 'bail|required',
            'date' => 'bail|required',
            'time' => 'bail|required',
            'doctor_id' => 'bail|required_if:prescription_required,1',
            'prescription' => 'bail|required_if:prescription_required,1',
        ]);
        $data = $request->except(['amount', 'payment_status', 'user_id', 'report_id', 'upload_report']);
        $lab = Lab::findOrFail($request->lab_id);
        $data['report_id'] = '#'.rand(100000, 999999);
        if (isset($data['prescription'])) {
            $data['prescription'] = (new CustomController)->safeUpload(
                $data['prescription'],
                public_path().'/report_prescription/upload',
                CustomController::DOCUMENT_EXTENSIONS
            );
        }
        $data['user_id'] = auth()->user()->id;
        [$data, $amount] = UserApiController::priceLabTests($data, $lab->id);
        if ($amount <= 0) {
            return response(['success' => false, 'msg' => __('Please select at least one test.')], 422);
        }
        $data['amount'] = $amount;
        $data = (new PaymentGatewayService)->resolve($data, Report::class, auth()->id());
        $data = array_filter($data, function ($a) {
            return $a !== '' && $a !== null;
        });
        $report = Report::create($data);
        $settle = [];

        $com = $lab->commission * $amount;
        $admin_commission = $com / 100;
        $lab_commission = $amount - $admin_commission;

        $settle['lab_id'] = $lab->id;
        $settle['report_id'] = $report->id;
        $settle['admin_amount'] = $admin_commission;
        $settle['lab_amount'] = $lab_commission;
        $settle['payment'] = $report->payment_status == 1 ? 1 : 0;
        $settle['lab_status'] = 0;
        LabSettle::create($settle);

        return response(['success' => true]);
    }

    public function booking($id, $name)
    {
        $doctor = Doctor::with(['category', 'expertise'])->find($id);
        if (! $doctor || (int) ($doctor->status ?? 0) !== 1 || (int) ($doctor->is_approved ?? 0) !== 1) {
            abort(404);
        }
        $patient_addressess = UserAddress::where('user_id', auth()->user()->id)->get();

        $patient_details = [];
        $patient_details['name'] = auth()->user()->name;
        $patient_details['phone'] = str_replace(' ', '', auth()->user()->phone);
        $patient_details['age'] = Carbon::parse(auth()->user()->dob)->age;

        UserAddress::where('user_id', auth()->user()->id)->get();
        $today_timeslots = (new CustomController)->timeSlot($id, Carbon::today(env('timezone'))->format('Y-m-d'));
        $doctor->hospital = (new CustomController)->getHospital($id);
        $setting = Setting::first();
        $currency = $setting->currency_symbol;
        $insurers = Insurer::where('status', 1)->get();

        return view('website.appointment_booking', compact('doctor', 'patient_addressess', 'today_timeslots', 'currency', 'setting', 'insurers', 'patient_details'));
    }

    public function pharmacy(Request $request)
    {
        $request->validate([
            'pharmacy_lat' => ['nullable', 'required_with:pharmacy_lang', 'numeric', 'between:-90,90'],
            'pharmacy_lang' => ['nullable', 'required_with:pharmacy_lat', 'numeric', 'between:-180,180'],
        ]);
        $pharmacy = Pharmacy::whereStatus(1);
        $data = $request->all();
        $data = array_filter($data, function ($a) {
            return $a !== '';
        });
        if (isset($data['pharmacy_lat']) && isset($data['pharmacy_lang'])) {
            $data = $request->all();
            $radius = Setting::first()->radius;
            $pharmacy = $pharmacy->GetByDistance($data['pharmacy_lat'], $data['pharmacy_lang'], $radius);
        }
        if (isset($data['search_pharmacy'])) {
            $pharmacy = $pharmacy->where('name', 'LIKE', '%'.$request->search_pharmacy.'%');
        }
        if (is_array($request->input('category'))) {
            $data = $request->all();
            if (in_array('latest', $data['category'])) {
                $pharmacy = $pharmacy->orderBy('id', 'DESC');
            }
            if ((in_array('opening', $data['category']) || in_array('availability', $data['category']))) {
                $Ids = [];
                $current_time = Carbon::now(env('timezone'));
                $current_day = Carbon::now(env('timezone'))->format('l');
                $tempPharmacy = Pharmacy::whereStatus(1)->get();
                foreach ($tempPharmacy as $value) {
                    $pharmacyHours = PharmacyWorkingHour::where([['pharmacy_id', $value->id], ['day_index', $current_day], ['status', 1]])->first();
                    if ($pharmacyHours) {
                        $hours = json_decode($pharmacyHours->period_list);
                        foreach (($hours ?? []) as $hour) {
                            $temp = $current_time->between($hour->start_time, $hour->end_time);
                            if ($temp) {
                                array_push($Ids, $value->id);
                            }
                        }
                    }
                }
                $pharmacy = $pharmacy->whereIn('id', $Ids);
            }
        }
        if (isset($data['from'])) {
            $pharmacies = $pharmacy->get()->values()->all();
            foreach ($pharmacies as $pharmacy) {
                $dayname = Carbon::now(env('timezone'))->format('l');
                $workingHours = PharmacyWorkingHour::where([['pharmacy_id', $pharmacy->id], ['day_index', $dayname]])->first()?->period_list;
                $pharmacy['openTime'] = (json_decode($workingHours ?? '[]')[0]->start_time ?? null);
            }
            $view = view('website.display_pharmacy', compact('pharmacies'))->render();

            return response()->json(['html' => $view, 'success' => true]);
        }
        $pharmacies = $pharmacy->orderBy('id')->paginate(10);
        $pharmacies = $pharmacies->toArray();
        $hoursByFacility = PharmacyWorkingHour::whereIn('pharmacy_id', array_column($pharmacies['data'], 'id'))
            ->where('day_index', Carbon::now(env('timezone'))->format('l'))
            ->where('status', 1)->orderBy('id')->get()->groupBy('pharmacy_id');
        foreach ($pharmacies['data'] as &$pharmacy) {
            $workingHours = $hoursByFacility->get($pharmacy['id'])?->first()?->period_list;
            $pharmacy['openTime'] = json_decode($workingHours ?? '[]')[0]->start_time ?? null;
        }
        unset($pharmacy);

        if ($request->ajax()) {
            $view = view('website.display_pharmacy', compact('pharmacies'))->render();

            return response()->json(['html' => $view, 'meta' => ['current_page' => $pharmacies['current_page'], 'last_page' => $pharmacies['last_page']], 'success' => true]);
        }

        return view('website.pharmacy', compact('pharmacies'));
    }

    public function downloadPDF($id)
    {
        $id = Prescription::where('id', $id)->where('user_id', auth()->id())->firstOrFail();
        $pathToFile = public_path().'/prescription/upload/'.$id->pdf;
        $name = $id->pdf;
        $headers = ['Content-Type: application/pdf'];

        return response()->download($pathToFile, $name, $headers);
    }

    public function pharmacyDetails($id, $name)
    {
        $dayname = Carbon::now(env('timezone'))->format('l');
        $pharmacy = Pharmacy::whereStatus(1)->findOrFail($id);
        $workingHours = PharmacyWorkingHour::where([['pharmacy_id', $pharmacy['id']], ['day_index', $dayname]])->first()->period_list;
        $pharmacy['openTime'] = json_decode($workingHours)[0]->start_time;
        $today_date[] = Carbon::now(env('timezone'))->format('M d, Y');
        $today_date[] = PharmacyWorkingHour::where([['pharmacy_id', $id], ['day_index', Carbon::now(env('timezone'))->format('l')]])->first()->period_list;
        $currently_open = 0;
        foreach (json_decode($today_date[1]) as $tDate) {
            if (Carbon::now(env('timezone'))->between(Carbon::parse($tDate->start_time), Carbon::parse($tDate->end_time))) {
                $currently_open = 1;
            }
        }
        $pharmacyWorkingHours = PharmacyWorkingHour::where('pharmacy_id', $pharmacy['id'])->get();

        return view('website.pharmacy_detail', compact('pharmacy', 'today_date', 'workingHours', 'pharmacyWorkingHours'));
    }

    public function pharmacyProduct(Request $request, $id, $name)
    {
        $pharmacy = Pharmacy::whereStatus(1)->findOrFail($id);
        $categories = MedicineCategory::whereStatus(1)->orderBy('id', 'DESC')->get();
        $currency = Setting::first()->currency_symbol;
        $medicine = Medicine::where('pharmacy_id', $id);
        if ($request->has('from')) {
            if ($request->has('category')) {
                $medicines = $medicine->whereIn('medicine_category_id', $request->category)->get();
                $view = view('website.display_medicine', compact('medicines', 'currency'))->render();

                return response()->json(['html' => $view, 'success' => true]);
            }

            if ($request->has('medicine_name')) {
                $medicines = $medicine->where('name', 'like', '%'.$request->medicine_name.'%')->get();
                $view = view('website.display_medicine', compact('medicines', 'currency'))->render();

                return response()->json(['html' => $view, 'success' => true]);
            }
        }

        $medicines = $medicine->paginate(5);
        $medicines = $medicines->toArray();

        if ($request->ajax()) {
            $view = view('website.display_medicine', compact('medicines', 'currency'))->render();

            return response()->json(['html' => $view, 'meta' => $medicines, 'success' => true]);
        }

        return view('website.pharmacy_product', compact('pharmacy', 'medicines', 'currency', 'categories'));
    }

    public function getDeliveryCharge(Request $request)
    {
        $address = UserAddress::where('user_id', auth()->id())->findOrFail($request->address_id);
        $pharmacy = Pharmacy::findOrFail(Session::get('pharmacy')?->id);
        $delivery_charge = (new MedicineOrderPricing)->deliveryCharge($pharmacy, $address);

        return response(['success' => true, 'data' => ['delivery_charge' => intval($delivery_charge), 'currency' => Setting::first()->currency_symbol]]);
    }

    public function signup()
    {
        return view('website.signup');
    }

    public function labs(Request $request)
    {
        $request->validate([
            'lab_lat' => ['nullable', 'required_with:lab_lang', 'numeric', 'between:-90,90'],
            'lab_lang' => ['nullable', 'required_with:lab_lat', 'numeric', 'between:-180,180'],
        ]);
        $data = $request->all();
        $data = array_filter($data, function ($a) {
            return $a !== '';
        });
        $dayname = Carbon::now(env('timezone'))->format('l');
        $lab = Lab::with('user')->whereStatus(1);

        if (isset($data['lab_lat']) && isset($data['lab_lang'])) {
            $radius = Setting::first()->radius;
            $lab = $lab->GetByDistance($data['lab_lat'], $data['lab_lang'], $radius);
        }
        if (isset($data['search_val'])) {
            $lab = $lab->where('name', 'LIKE', '%'.$data['search_val'].'%');
        }
        if (isset($data['category']) && in_array('latest', $data['category'])) {
            $labs = $lab->orderBy('id', 'desc');
        }
        if (isset($data['category']) && in_array('availability', $data['category'])) {
            $lab = $lab->whereIn('id', $this->getCurrentlyOpenLabsIds($lab));
        }

        if ($request->has('from') && $request->from == 'js') {
            $labs = $lab->get();
            foreach ($labs as $lab) {
                $workingHours = LabWorkHours::where([['lab_id', $lab->id], ['day_index', $dayname]])->first()?->period_list;
                $lab['openTime'] = (json_decode($workingHours ?? '[]')[0]->start_time ?? null);
            }

            $view = view('website.display_labs', compact('labs'))->render();

            return response()->json(['html' => $view, 'success' => true]);
        }

        $labs = $lab->orderBy('id')->paginate(5);
        $labs = $labs->toArray();
        $hoursByFacility = LabWorkHours::whereIn('lab_id', array_column($labs['data'], 'id'))
            ->where('day_index', Carbon::now(env('timezone'))->format('l'))
            ->where('status', 1)->orderBy('id')->get()->groupBy('lab_id');
        foreach ($labs['data'] as &$lab) {
            $workingHours = $hoursByFacility->get($lab['id'])?->first()?->period_list;
            $lab['openTime'] = json_decode($workingHours ?? '[]')[0]->start_time ?? null;
        }
        unset($lab);
        if ($request->ajax()) {
            $view = view('website.display_labs', compact('labs'))->render();

            return response()->json(['html' => $view, 'meta' => ['current_page' => $labs['current_page'], 'last_page' => $labs['last_page']], 'success' => true]);
        }

        return view('website.laboratory', compact('labs'));
    }

    private function getCurrentlyOpenLabsIds($labs)
    {
        $currentDay = now()->format('l'); // "Monday", etc.
        $currentTime = now()->format('h:i A'); // "03:45 PM"

        $labs = $labs->whereHas('workHours', function ($query) use ($currentDay) {
            $query->where('day_index', $currentDay)
                ->where('status', 1);
        })->with('workHours')->get();

        return $labs->filter(function ($lab) use ($currentDay, $currentTime) {
            foreach ($lab->workHours as $hour) {
                if ($hour->day_index !== $currentDay) {
                    continue;
                }

                $periods = json_decode($hour->period_list, true);

                foreach ($periods as $period) {
                    $start = Carbon::createFromFormat('h:i A', $period['start_time']);
                    $end = Carbon::createFromFormat('h:i A', $period['end_time']);
                    $now = Carbon::createFromFormat('h:i A', $currentTime);

                    if ($now->between($start, $end)) {
                        return true;
                    }
                }
            }

            return false;
        })->pluck('id')->toArray();
    }

    public function labTest($id, $name)
    {
        $lab = Lab::whereStatus(1)->findOrFail($id);
        $pathologyCategories = PathologyCategory::where('status', 1)->get();
        $doctors = Doctor::whereStatus(1)->get();
        $date = Carbon::now(env('timezone'))->format('Y-m-d');
        $timeslots = (new CustomController)->LabtimeSlot($lab->id, $date);
        $radiology_categories = RadiologyCategory::whereStatus(1)->get();
        $setting = Setting::first();

        return view('website.report_test', compact('lab', 'pathologyCategories', 'setting', 'doctors', 'timeslots', 'radiology_categories'));
    }

    public function radiology_category_wise($lab_id)
    {
        $pathology = Radiology::where([['lab_id', $lab_id], ['status', 1]])->get();

        return response(['success' => true, 'data' => $pathology]);
    }

    public function single_radiology_details(Request $request)
    {
        $radiology = Radiology::where([['lab_id', $request->lab_id], ['status', 1]])->whereIn('id', $request->id)->get();
        $currency = Setting::first()->currency_symbol;
        $total = $radiology->sum('charge');

        return response(['success' => true, 'data' => $radiology, 'total' => $total, 'currency' => $currency]);
    }

    public function lab_timeslot(Request $request)
    {
        $timeslots = (new CustomController)->LabtimeSlot($request->lab_id, $request->date);

        return response(['success' => true, 'data' => $timeslots, 'date' => Carbon::parse($request->date)->format('d M')]);
    }

    public function pathology_category_wise($lab_id)
    {
        $pathology = Pathology::where([['lab_id', $lab_id], ['status', 1]])->get();

        return response(['success' => true, 'data' => $pathology]);
    }

    public function single_pathology_details(Request $request)
    {
        $pathology = Pathology::where([['lab_id', $request->lab_id], ['status', 1]])->whereIn('id', $request->id)->get();
        $currency = Setting::first()->currency_symbol;
        $total = $pathology->sum('charge');

        return response(['success' => true, 'total' => $total, 'data' => $pathology, 'currency' => $currency]);
    }

    public function patientLogin(Request $request)
    {
        if ($request->has('email') && $request->has('password')) {
            if (Auth::attempt(['email' => request('email'), 'password' => request('password')])) {
                $user = Auth::user();

                if ($user->status) {
                    if ($user->verify) {
                        if (auth()->user()->hasRole('doctor')) {
                            return redirect()->intended('doctor_home');
                        } else {
                            return redirect()->intended('/');
                        }
                    } else {
                        Session::put('verified_user', $user);

                        return redirect('send_otp');
                    }
                } else {
                    Auth::logout();

                    return redirect()->back()->with('error', __('You are block by admin please contact admin'));
                }
            } else {
                return redirect()->back()->with('error', __('Invalid Email Or Password'));
            }
        }

        return view('website.login');
    }

    // BookAppointment
    public function bookAppointment(Request $request)
    {
        $data = $request->except(['amount', 'payment_status', 'appointment_status', 'admin_commission', 'doctor_commission', 'cancel_by', 'cancel_reason', 'discount_id', 'discount_price', 'is_from', 'scheduled_notification_id_doctor', 'scheduled_notification_id_patient', 'user_id', 'appointment_id', 'zoom_url']);
        $request->validate([
            'appointment_for' => 'bail|required',
            'visit_type' => 'bail|nullable|in:video_call,home_visit',
            'illness_information' => 'bail|required',
            'patient_name' => 'bail|required',
            'age' => 'bail|required|numeric',
            'patient_address' => 'bail|required',
            'phone_no' => 'bail|required|numeric',
            'drug_effect' => 'bail|required',
            'note' => 'bail|required',
            'date' => 'bail|required',
            'hospital_id' => 'bail|nullable',
            'time' => 'bail|required|date_format:h:i a',
            'end_time' => 'bail|nullable|string',
            'duration_minutes' => 'bail|nullable|integer|min:15',
            'policy_insurer_name' => 'bail|required_if:is_insured,1',
            'policy_number' => 'bail|required_if:is_insured,1',
        ]);
        $setting = Setting::first();
        $doctor = Doctor::findOrFail($data['doctor_id']);
        $date = $data['date'];
        $time = $data['time'];
        $durationMinutes = null;
        $endTime = null;
        if (! empty($data['duration_minutes'])) {
            $durationMinutes = (int) $data['duration_minutes'];
            $startCarbon = \Carbon\Carbon::parse($date.' '.$time);
            $endTime = $startCarbon->copy()->addMinutes($durationMinutes)->format('h:i a');
        } elseif (! empty($data['end_time'])) {
            $endTime = $data['end_time'];
            $startCarbon = \Carbon\Carbon::parse($date.' '.$time);
            $endCarbon = \Carbon\Carbon::parse($date.' '.$endTime);
            $durationMinutes = (int) $startCarbon->diffInMinutes($endCarbon);
        } else {
            $timeslot = $doctor->timeslot == 'other' ? $doctor->custom_timeslot : $doctor->timeslot;
            $durationMinutes = max(15, (int) $timeslot);
            $startCarbon = \Carbon\Carbon::parse($date.' '.$time);
            $endTime = $startCarbon->copy()->addMinutes($durationMinutes)->format('h:i a');
        }
        $data['end_time'] = $endTime;
        $data['duration_minutes'] = $durationMinutes;
        if ($doctor->hourly_rate !== null && (float) $doctor->hourly_rate > 0) {
            $data['amount'] = round((float) $doctor->hourly_rate * ($durationMinutes / 60), 2);
        } else {
            $data['amount'] = (float) $doctor->appointment_fees;
        }
        $offer = $request->filled('discount_id')
            ? Offer::findApplicable(Offer::find($request->discount_id)?->offer_code, auth()->id(), $doctor->id, now(env('timezone'))->toDateString())
            : null;
        if ($offer) {
            $data['discount_id'] = $offer->id;
            $data['discount_price'] = $offer->discountFor($data['amount']);
            $data['amount'] = round($data['amount'] - $data['discount_price'], 2);
        }
        if (! (new CustomController)->slotAvailable($data['doctor_id'], $date, $time, $durationMinutes)) {
            return redirect()->back()->with('error', 'This slot is no longer available.');
        }
        $data['appointment_id'] = '#'.rand(100000, 999999);
        $data['user_id'] = auth()->user()->id;
        $data['appointment_status'] = 'pending';
        $data['is_from'] = '0';
        if (empty($data['visit_type']) || ! in_array($data['visit_type'], ['video_call', 'home_visit'])) {
            $data['visit_type'] = 'video_call';
        }
        if ($request->hasFile('report_image')) {
            $report = [];
            $reportImages = $request->file('report_image');
            foreach ($reportImages as $image) {
                array_push($report, (new \App\Services\PrivateAppointmentReportStorage)->storeUpload($image));
            }
            $data['report_image'] = json_encode($report);
        }
        $data = (new PaymentGatewayService)->resolve($data, Appointment::class, auth()->id());
        if ($doctor->based_on == 'commission') {
            $comm = $data['amount'] * $doctor->commission_amount;
            $data['admin_commission'] = intval($comm / 100);
            $data['doctor_commission'] = intval($data['amount'] - $data['admin_commission']);
        } else {
            DoctorSubscription::where('doctor_id', $doctor->id)->latest()->first()?->increment('booked_appointment');
        }
        $data = array_filter($data, function ($a) {
            return $a !== '' && $a !== null;
        });
        $appointment = Appointment::create($data);
        $offer?->increment('use_count');

        /**
         * Send Mail to Doctor
         */
        $template = NotificationTemplate::where('title', 'doctor book appointment')->first();
        $doc_msg_content = $template->msg_content;
        $doc_mail_content = $template->mail_content;

        $placeholders = [
            '{{doctor_name}}' => $doctor->name,
            '{{appointment_id}}' => $appointment->appointment_id,
            '{{date}}' => $appointment->date,
            '{{user_name}}' => auth()->user()->name,
            '{{app_name}}' => $setting->business_name,
        ];

        $placeholder_values = array_values($placeholders);
        $placeholder_keys = array_keys($placeholders);
        $mail1 = str_ireplace($placeholder_keys, $placeholder_values, $doc_mail_content);
        $msg1 = str_ireplace($placeholder_keys, $placeholder_values, $doc_msg_content);

        $doctor_user = User::where('id', $doctor->user_id)->first();

        /**
         * Send Mail to Doctor
         */
        if ($setting->doctor_mail == 1) {
            $config = [
                'driver' => $setting->mail_mailer,
                'host' => $setting->mail_host,
                'port' => $setting->mail_port,
                'from' => ['address' => $setting->mail_from_address, 'name' => $setting->mail_from_name],
                'encryption' => $setting->mail_encryption,
                'username' => $setting->mail_username,
                'password' => $setting->mail_password,
            ];
            Config::set('mail', $config);
            Mail::to($doctor_user->email)->send(new SendMail($mail1, $template->subject));
        }

        /**
         * Send Push Notification to Doctor using Onesignal
         */
        if ($setting->doctor_notification == 1 && $doctor_user->device_token) {
            // / old code using curl
            //     $content1 = array(
            //         "en" => $msg1
            //     );

            //     $fields1 = array(
            //         'app_id' => $setting->doctor_app_id,
            //         'include_player_ids' => array($doctor_user->device_token),
            //         'data' => null,
            //         'contents' => $content1
            //     );

            //     $fields1 = json_encode($fields1);

            //     $ch = curl_init();
            //     curl_setopt($ch, CURLOPT_URL, "https://onesignal.com/api/v1/notifications");
            // curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json; charset=utf-8', 'Authorization: Basic ' . $setting->doctor_api_key));
            //     curl_setopt($ch, CURLOPT_RETURNTRANSFER, TRUE);
            //     curl_setopt($ch, CURLOPT_HEADER, FALSE);
            //     curl_setopt($ch, CURLOPT_POST, TRUE);
            //     curl_setopt($ch, CURLOPT_POSTFIELDS, $fields1);
            //     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);

            //     $response = curl_exec($ch);
            //     curl_close($ch);

            if (isset($doctor_user->device_token)) {
                try {
                    Config::set('onesignal.app_id', $setting->doctor_app_id);
                    Config::set('onesignal.rest_api_key', $setting->doctor_api_key);
                    Config::set('onesignal.user_auth_key', $setting->doctor_auth_key);
                    \Artisan::call('cache:clear');
                    \Artisan::call('config:clear');
                    \Artisan::call('route:clear');
                    \Artisan::call('view:clear');

                    OneSignal::sendNotificationToUser(
                        $msg1,
                        $doctor_user->device_token,
                        $url = null,
                        $data = null,
                        $buttons = null,
                        $schedule = null,
                        $setting->business_name
                    );
                } catch (\Exception $e) {
                    info('OneSignal Error: '.$e->getMessage());
                }
            }

            $doctor_notification = [];
            $doctor_notification['user_id'] = auth()->user()->id;
            $doctor_notification['doctor_id'] = $appointment->doctor_id;
            $doctor_notification['user_type'] = 'doctor';
            $doctor_notification['title'] = 'create appointment';
            $doctor_notification['message'] = $msg1;
            Notification::create($doctor_notification);
        }

        /**
         * Send Mail to User
         */
        $template = NotificationTemplate::where('title', 'create appointment')->first();
        $msg_content = $template->msg_content;
        $mail_content = $template->mail_content;

        $placeholders = [
            '{{user_name}}' => auth()->user()->name,
            '{{appointment_id}}' => $appointment->appointment_id,
            '{{date}}' => $appointment->date,
            '{{time}}' => $appointment->time,
            '{{app_name}}' => $setting->business_name,
        ];

        $placeholder_keys = array_keys($placeholders);
        $placeholder_values = array_values($placeholders);
        $mail1 = str_ireplace($placeholder_keys, $placeholder_values, $mail_content);
        $msg1 = str_ireplace($placeholder_keys, $placeholder_values, $msg_content);

        if ($setting->patient_mail == 1) {
            $config = [
                'driver' => $setting->mail_mailer,
                'host' => $setting->mail_host,
                'port' => $setting->mail_port,
                'from' => ['address' => $setting->mail_from_address, 'name' => $setting->mail_from_name],
                'encryption' => $setting->mail_encryption,
                'username' => $setting->mail_username,
                'password' => $setting->mail_password,
            ];
            Config::set('mail', $config);
            Mail::to(auth()->user()->email)->send(new SendMail($mail1, $template->subject));
        }

        /**
         * Send Push Notification to User using Onesignal
         */
        if ($setting->patient_notification == 1) {

            if (isset(auth()->user()->device_token)) {
                try {
                    Config::set('onesignal.app_id', $setting->patient_app_id);
                    Config::set('onesignal.rest_api_key', $setting->patient_api_key);
                    Config::set('onesignal.user_auth_key', $setting->patient_auth_key);

                    \Artisan::call('cache:clear');
                    \Artisan::call('config:clear');
                    \Artisan::call('route:clear');
                    \Artisan::call('view:clear');
                    OneSignal::sendNotificationToUser(
                        $msg1,
                        auth()->user()->device_token,
                        $url = null,
                        $data = null,
                        $buttons = null,
                        $schedule = null,
                        $setting->business_name
                    );
                } catch (\Exception $e) {
                    info('OneSignal Error: '.$e->getMessage());
                }

                (new CustomController)->scheduledReminderNotification($appointment->id);
            }

            $user_notification = [];
            $user_notification['user_id'] = auth()->user()->id;
            $user_notification['doctor_id'] = $appointment->doctor_id;
            $user_notification['user_type'] = 'user';
            $user_notification['title'] = 'create appointment';
            $user_notification['message'] = $msg1;
            Notification::create($user_notification);
        }

        return response(['success' => true]);
    }

    // Check Coupon
    public function checkCoupon(Request $request)
    {
        $request->validate(['offer_code' => 'bail|required', 'doctor_id' => 'bail|required|integer']);
        $doctor = Doctor::findOrFail($request->doctor_id);
        $offer = Offer::findApplicable($request->offer_code, auth()->id(), $doctor->id, now(env('timezone'))->toDateString());
        if (! $offer) {
            return response(['success' => false, 'data' => __('Coupon code is invalid...!!')]);
        }
        $fee = (float) $doctor->appointment_fees;
        $price = $offer->discountFor($fee);

        return response(['success' => true, 'data' => [
            'discount_id' => $offer->id,
            'price' => $price,
            'finalAmount' => $fee - $price,
        ], 'currency' => Setting::first()->currency_symbol]);
    }

    public function displayHospital(Request $request)
    {
        $request->validate([
            'patient_address_id' => 'bail|required',
            'doctor_id' => 'bail|required',
        ]);
        $hospitals = (new CustomController)->getHospital($request->doctor_id);
        $address = UserAddress::find($request->patient_address_id);
        foreach ($hospitals as $hospital) {
            $hospital->distance = number_format($this->distance($address->lat, $address->lang, $hospital->lat, $hospital->lng), 2);
        }

        return response(['success' => true, 'data' => $hospitals]);
    }

    public function displayTimeslot(Request $request)
    {
        $timeslots = (new CustomController)->timeSlot($request->doctor_id, $request->date);

        return response(['success' => true, 'data' => $timeslots, 'date' => Carbon::parse($request->date)->format('d M')]);
    }

    public function ourBlogs(Request $request)
    {
        $data = $request->all();
        $blog = Blog::where('status', 1);
        if (isset($data['search_val']) && $data['search_val'] != '') {
            $blog->where('title', 'LIKE', '%'.$data['search_val'].'%');
        }
        if (isset($data['from'])) {
            $blogs = $blog->get()->values()->all();
            if ($blogs !== null) {
                $view = view('website.display_blogs', compact('blogs'))->render();

                return response()->json(['html' => $view, 'count' => count($blogs), 'meta' => $blogs, 'success' => true]);
            } else {
                // dd('hello');
            }
        }
        $blogs = $blog->get()->values()->all();

        return view('website.our_blogs', compact('blogs'));
    }

    public function ourOffers()
    {
        $offers = Offer::whereStatus(1)->get();
        $currency = Setting::first()->currency_symbol;

        return view('website.our_offers', compact('offers', 'currency'));
    }

    public function singleBlog($id, $name)
    {
        $blog = Blog::where('status', 1)->findOrFail($id);

        return view('website.our_blog_single', compact('blog'));
    }

    public function checkFavourite($doctor_id)
    {
        if (auth()->user() != null) {
            if (Faviroute::where([['user_id', auth()->user()->id], ['doctor_id', $doctor_id]])->first()) {
                return true;
            }

            return false;
        }

        return false;
    }

    public function calculateRate($count, $doctor_id)
    {
        $review = Review::where([['doctor_id', $doctor_id], ['rate', $count]])->get();
        if (count($review) > 0) {
            // return (count($review) * 5) / 100;
            $totalRate = 0;
            foreach ($review as $r) {
                $totalRate = $totalRate + $r->rate;
            }

            return round($totalRate / count($review), 1);
        } else {
            return 0;
        }
    }

    public function addCart(Request $request)
    {
        // Session::forget('cart');
        $data = $request->all();
        $medicine = Medicine::find($data['id']);
        $cartString = '';
        if (Session::get('cart') == null) {
            if ($medicine->total_stock > $medicine->use_stock) {
                if ($data['operation'] == 'plus') {
                    $master = [];
                    $master['id'] = $request->id;
                    $master['price'] = intval($medicine->price_pr_strip);
                    $master['original_price'] = intval($medicine->price_pr_strip);
                    $master['qty'] = 1;
                    $master['image'] = $medicine->full_image;
                    $master['name'] = $medicine->name;
                    $master['prescription_required'] = $medicine->prescription_required;
                    $master['available_stock'] = $medicine->total_stock - $medicine->use_stock;
                    $master['use_stock'] = intval($medicine->use_stock) + 1;
                    Session::push('cart', $master);
                    Session::put('pharmacy', Pharmacy::find($data['pharmacy_id']));
                    $price = intval($medicine->price_pr_strip);
                    $qty = 1;

                    $cartString .= '<div class="flex flex-row h-10 w-full rounded-lg relative bg-transparent mt-1">';
                    $cartString .= '<button id="minus'.$medicine['id'].'" onclick="addCart('.$medicine->id.','.'`minus`'.')"  data-action="decrement" class="border-l border-t border-b border-white-light text-black-600 hover:text-black-700 h-8 w-6 cursor-pointer">';
                    $cartString .= '<span class="m-auto text-2xl font-thin">−</span>';
                    $cartString .= '</button>';
                    $cartString .= '<input id="txtCart'.$request->id.'" type="number" readonly class="border-t border-b border-white-light outline-none focus:outline-none text-center w-10 font-semibold text-md hover:text-black focus:text-black md:text-basecursor-default flex items-center text-primary h-8" name="custom-input-number" value="1"></input>';
                    $cartString .= '<button onclick="addCart('.$medicine->id.','.'`plus`'.')"  data-action="increment" class="border-r border-t border-b border-white-light text-black-600 hover:text-black-700 h-8 w-6 cursor-pointer">';
                    $cartString .= '<span class="m-auto text-2xl font-thin">+</span>';
                    $cartString .= '</button>';
                    $cartString .= '</div>';

                    $total_items = count(Session::get('cart'));
                    $total_price = array_sum(array_column(Session::get('cart'), 'price'));

                    return response(['success' => true, 'data' => ['cartString' => $cartString, 'item_price' => $medicine->price_pr_strip, 'total_items' => $total_items, 'qty' => 1, 'total_price' => $total_price]]);
                }
            } else {
                return response(['success' => false, 'data' => 'Out of stock']);
            }
        } else {
            if (Session::get('pharmacy')->id == $data['pharmacy_id']) {
                $session = Session::get('cart');
                if (in_array($request->id, array_column(Session::get('cart'), 'id'))) {
                    foreach ($session as $key => $value) {
                        if ($session[$key]['qty'] < $value['available_stock']) {
                            if ($value['id'] == $data['id']) {
                                if ($data['operation'] == 'plus') {
                                    if ($medicine->total_stock > $medicine->use_stock) {
                                        $session[$key]['qty'] += 1;
                                        $session[$key]['price'] = $session[$key]['price'] + $medicine->price_pr_strip;
                                        $session[$key]['use_stock'] = $session[$key]['use_stock'] + 1;
                                        $price = $session[$key]['price'];
                                        $qty = $session[$key]['qty'];
                                    } else {
                                        return response(['success' => false, 'data' => 'out of stock']);
                                    }
                                } else {
                                    if ($session[$key]['qty'] > 0) {
                                        $session[$key]['qty'] -= 1;
                                        $session[$key]['price'] = $session[$key]['price'] - $medicine->price_pr_strip;
                                        $session[$key]['use_stock'] = $session[$key]['use_stock'] - 1;
                                        $price = $session[$key]['price'];
                                        $qty = $session[$key]['qty'];
                                    }
                                    if (intval($session[$key]['qty']) == 0) {
                                        $cartString .= '<a href="javascript:void(0);" onclick="addCart('.$session[$key]['id'].',`plus`)" class="cart text-primary cursor-pointer">';
                                        $cartString .= '<i class="fa-solid fa-bag-shopping"></i></a>';
                                        unset($session[$key]);
                                    }
                                }
                            }
                        } else {
                            return response(['success' => false, 'data' => 'Out of stock']);
                        }
                    }
                    Session::put('cart', array_values($session));
                    $total_items = count(Session::get('cart'));
                    $total_price = array_sum(array_column(Session::get('cart'), 'price'));

                    return response(['success' => true, 'data' => ['qty' => $qty, 'item_price' => $price, 'total_items' => $total_items, 'total_price' => $total_price, 'cartString' => $cartString]]);
                } else {
                    if ($medicine->total_stock > $medicine->use_stock) {
                        if ($data['operation'] == 'plus') {
                            $master = [];
                            $master['id'] = $request->id;
                            $master['price'] = intval($medicine->price_pr_strip);
                            $master['original_price'] = intval($medicine->price_pr_strip);
                            $master['qty'] = 1;
                            $master['image'] = $medicine->full_image;
                            $master['name'] = $medicine->name;
                            $master['prescription_required'] = $medicine->prescription_required;
                            $master['available_stock'] = $medicine->total_stock - $medicine->use_stock;
                            $master['use_stock'] = intval($medicine->use_stock) + 1;
                            array_push($session, $master);
                            $price = intval($medicine->price_pr_strip);
                            $qty = 1;
                            // $cartString .= '<div class="counter">';
                            // $cartString .= '<div class="d-flex align-items-center ">';
                            // $cartString .= '<span class="minus btn" onclick="addCart('.$medicine->id.','."`minus`".')"  id="minus'.$medicine->id.'" href="javascrip:void(0)">-</span>';
                            // $cartString .= '<p class="value text-center m-auto" id="txtCart'.$medicine->id.'" name="quantity'.$medicine->id.'">1</p>';
                            // $cartString .= '<span class="incris btn" onclick="addCart('.$medicine->id.','."`plus`".')"  id="plus'.$medicine->id.'" href="javascrip:void(0)">+</span>';
                            // $cartString .= '</div></div>';

                            $cartString .= '<div class="flex flex-row h-10 w-full rounded-lg relative bg-transparent mt-1">';
                            $cartString .= '<button id="minus'.$medicine['id'].'" onclick="addCart('.$medicine->id.','.'`minus`'.')"  data-action="decrement" class="border-l border-t border-t border-b border-white-light text-black-600 hover:text-black-700 h-8 w-6 cursor-pointer">';
                            $cartString .= '<span class="m-auto text-2xl font-thin">−</span>';
                            $cartString .= '</button>';
                            $cartString .= '<input id="txtCart'.$request->id.'" type="number" readonly class="border-t border-b border-white-light outline-none focus:outline-none text-center w-10 font-semibold text-md hover:text-black focus:text-black md:text-basecursor-default flex items-center text-primary h-8" name="custom-input-number" value="1"></input>';
                            $cartString .= '<button onclick="addCart('.$medicine->id.','.'`plus`'.')"  data-action="increment" class="border-r border-t border-t border-b border-white-light text-black-600 hover:text-black-700 h-8 w-6 cursor-pointer">';
                            $cartString .= '<span class="m-auto text-2xl font-thin">+</span>';
                            $cartString .= '</button>';
                            $cartString .= '</div>';
                        }
                        Session::put('cart', array_values($session));
                        $total_items = count(Session::get('cart'));
                        $total_price = array_sum(array_column(Session::get('cart'), 'price'));

                        return response(['success' => true, 'data' => ['qty' => $qty, 'item_price' => $medicine->price_pr_strip, 'total_price' => $total_price, 'total_items' => $total_items, 'cartString' => $cartString]]);
                    } else {
                        return response(['success' => false, 'data' => 'Out of stock']);
                    }
                }
            } else {
                return response(['success' => false, 'data' => 'pharmacy not same']);
            }
        }
    }

    public function medicineDetails($id, $name)
    {
        $medicine = Medicine::find($id);
        $currency = Setting::first()->currency_symbol;

        return view('website.medicine_detail', compact('medicine', 'currency'));
    }

    public function viewCart()
    {
        if (Session::has('cart')) {
            $currency = Setting::first()->currency_symbol;

            return view('website.shopping_cart', compact('currency'));
        }

        return redirect()->back()->with('error', __('There is nothing in the cart!'));
    }

    public function removeSingleItem($cart_id)
    {
        $session = Session::get('cart', []);
        foreach ((array) $session as $key => $value) {
            if (isset($cart_id)) {
                if ($value['id'] == $cart_id) {
                    unset($session[$key]);
                }
            }
        }
        $session = (array) $session;
        session(['cart' => $session]);
        if (count(Session::get('cart')) <= 0) {
            session()->forget('cart');
            session()->forget('pharmacy');
        }
        if (count($session) >= 1) {
            return redirect()->back();
        } else {
            return redirect('/');
        }
    }

    public function addReview(Request $request)
    {
        (new CustomController)->cancel_max_order();
        $request->validate([
            'review' => 'bail|required',
            'rate' => 'bail|required',
        ]);
        $appointment = Review::reviewableAppointment($request->appointment_id, auth()->id());
        if (! $appointment) {
            return response(['success' => false, 'data' => __('Appointment Not Found.!!')]);
        }
        if (Review::where('appointment_id', $appointment->id)->exists()) {
            return response(['success' => false, 'data' => __('Review Already Added.!')]);
        }
        Review::create([
            'appointment_id' => $appointment->id,
            'doctor_id' => $appointment->doctor_id,
            'user_id' => auth()->id(),
            'review' => $request->review,
            'rate' => max(1, min(5, (int) $request->rate)),
        ]);

        return response(['success' => true]);
    }

    public function checkout()
    {
        if (config('payment_security.verified_web_medicine_checkout', false)) {
            return app(\App\Http\Controllers\Website\MedicineCheckoutController::class)->index(request());
        }
        $setting = Setting::first();
        $session = Session::get('cart');
        $grandTotal = 0;
        $prescription = 0;
        $is_shipping = null;
        foreach ($session as $value) {
            $prescription = $value['prescription_required'] == 1 ? 1 : 0;
            if ($is_shipping == null) {
                $is_shipping = Pharmacy::find(Medicine::find($value['id'])->pharmacy_id)->is_shipping ?? null;
            }
        }
        $master = [];
        $master['totalItems'] = count(Session::get('cart'));
        $master['setting'] = Setting::find(1);
        $master['prescription'] = $prescription;
        $master['address'] = UserAddress::where('user_id', auth()->user()->id)->get();
        $master['is_shipping'] = $is_shipping;

        return view('website.billing_detail', compact('setting', 'master'));
    }

    public function bookMedicine(Request $request)
    {
        if (config('payment_security.verified_web_medicine_checkout', false)) {
            return response()->json(['success'=>false,'msg'=>'Review the verified checkout page before placing an order.'],409);
        }
        $request->validate(['pdf' => 'bail|nullable|file|mimes:pdf|max:10240']);
        $pharmacy = Pharmacy::findOrFail(Session::get('pharmacy')?->id);
        $order = (new MedicineOrderPricing)->price($pharmacy, Session::get('cart') ?? [], $request->shipping_at, $request->address_id, auth()->id());
        $requiresPrescription = collect($order['lines'])->contains(fn ($line) => (int) $line['medicine']->prescription_required === 1);
        if ($requiresPrescription && ! $request->hasFile('pdf')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pdf'=>'A prescription is required for this order.']);
        }
        if ($request->hasFile('pdf') && ! config('medical_files.private_medicine_prescription_writes', false)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['pdf'=>'Secure prescription checkout is not yet available.']);
        }

        $data = [
            'pharmacy_id' => $pharmacy->id,
            'user_id' => auth()->id(),
            'medicine_id' => '#'.rand(100000, 999999),
            'payment_type' => $request->payment_type,
            'payment_token' => $request->payment_token,
            'amount' => $order['items_total'],
            'delivery_charge' => $order['delivery_charge'],
            'shipping_at' => $order['shipping_at'],
            'address_id' => $order['address_id'],
        ];
        $data = (new PaymentGatewayService)->resolve($data, PurchaseMedicine::class, auth()->id(), $order['items_total'] + $order['delivery_charge']);
        // Web checkout must match API checkout exactly.
        $split = PharmacyCommission::split((float) $order['items_total'], $pharmacy->commission_amount);
        $data['admin_commission'] = $split['platform'];
        $data['pharmacy_commission'] = $split['pharmacy'];

        DB::transaction(function () use ($data, $order, $request) {
            if ($request->hasFile('pdf')) {
                $data['pdf'] = (new \App\Services\PrivatePrescriptionStorage())->store($request->file('pdf'));
            }
            $purchase = PurchaseMedicine::create($data);
            (new \App\Services\PaymentReceiptClaimService())->claim($data, 'medicine', (int) $purchase->id, (int) $purchase->user_id);
            foreach ($order['lines'] as $line) {
                MedicineChild::create([
                    'purchase_medicine_id' => $purchase->id,
                    'medicine_id' => $line['medicine']->id,
                    'price' => $line['price'],
                    'qty' => $line['qty'],
                ]);
                MedicineStockGuard::consume((int) $line['medicine']->id, (int) $purchase->pharmacy_id, (int) $line['qty']);
            }
            PharmacySettle::create([
                'purchase_medicine_id' => $purchase->id,
                'pharmacy_id' => $purchase->pharmacy_id,
                'pharmacy_amount' => $purchase->pharmacy_commission,
                'admin_amount' => $purchase->admin_commission,
                'payment' => $purchase->payment_status == 1 ? 1 : 0,
                'pharmacy_status' => 0,
            ]);
        });
        session()->forget('cart');
        session()->forget('pharmacy');

        return response(['success' => true]);
    }

    public function aboutUs()
    {
        $aboutUs = Setting::first()->about_us;

        return view('website.about', compact('aboutUs'));
    }

    public function zoomDocPage()
    {
        $zoomDoc = Setting::first()->zoom_page_content;

        return view('website.zoom_documentation', compact('zoomDoc'));
    }

    public function privacy()
    {
        $privacy_policy = Setting::first()->privacy_policy;

        return view('website.privacy', compact('privacy_policy'));
    }

    public function userProfile()
    {
        (new CustomController)->cancel_max_order();
        $setting = Setting::first();
        $appointments = Appointment::with(['doctor', 'hospital'])->where('user_id', auth()->user()->id)->orderBy('id', 'DESC')->get();
        foreach ($appointments as $appointment) {
            $appointment->isReview = Review::where('appointment_id', $appointment->id)->exists();
        }
        $prescriptions = Prescription::with(['doctor', 'appointment'])->where('user_id', auth()->user()->id)->orderBy('id', 'DESC')->get();
        $purchaseMedicines = PurchaseMedicine::where('user_id', auth()->user()->id)->orderBy('id', 'DESC')->get();
        $currency = $setting->currency_symbol;
        $cancel_reason = $setting->cancel_reason;

        return view('website.user.user_profile', compact('appointments', 'purchaseMedicines', 'currency', 'prescriptions', 'cancel_reason'));
    }

    public function testReport()
    {
        $test_reports = Report::with('lab:id,name')->where('user_id', auth()->user()->id)->orderBy('id', 'DESC')->get();
        $currency = Setting::first()->currency_symbol;

        return view('website.user.test_report', compact('test_reports', 'currency'));
    }

    public function download_report($report_id)
    {
        $id = Report::where('id', $report_id)->where('user_id', auth()->id())->firstOrFail();
        if ($id->private_result_name) {
            abort_unless($id->workflow_status === 'released',404);
            return \App\Services\LabResultFile::download($id);
        }
        abort_unless(preg_match('/\A[a-zA-Z0-9_-]+\.(pdf|jpg|jpeg|png)\z/D',(string)$id->upload_report),404);
        $pathToFile = public_path().'/report_prescription/report/'.$id->upload_report;
        $name = $id->upload_report;

        return response()->download($pathToFile, $name);
    }

    public function patientAddress()
    {
        $addresses = UserAddress::where('user_id', auth()->user()->id)->get();
        $setting = Setting::first();

        return view('website.user.patient_address', compact('addresses', 'setting'));
    }

    public function favorite()
    {
        $fav_docs = Faviroute::where('user_id', auth()->user()->id)->get(['doctor_id']);
        $doctors = Doctor::whereIn('id', $fav_docs)->get();
        foreach ($doctors as $doctor) {
            $doctor->hospital = (new CustomController)->getHospital($doctor['id']);
            $doctor['is_fav'] = $this->checkFavourite($doctor->id);
        }
        $currency = Setting::first()->currency_symbol;

        return view('website.user.favorite', compact('doctors', 'currency'));
    }

    public function profileSetting()
    {
        $languages = Language::where('status', 1)->get();

        return view('website.user.profile_setting', compact('languages'));
    }

    public function changePassword()
    {
        return view('website.user.change_password');
    }

    public function single_report($report_id)
    {
        $report = Report::findOrFail($report_id);
        $user = auth()->user();
        $isOwner = $report->user_id == $user->id;
        $isOwningLab = $user->hasRole('laboratory') && Lab::where('user_id', $user->id)->value('id') == $report->lab_id;
        $isAdmin = ! $user->hasRole('laboratory') && $user->can('test_report');
        abort_unless($isOwner || $isOwningLab || $isAdmin, 404);
        $currency = Setting::first()->currency_symbol;

        return response(['success' => true, 'data' => $report, 'currency' => $currency]);
    }

    public function update_user_profile(Request $request)
    {
        $user = auth()->user();
        $data = $request->only(['name', 'email', 'dob', 'gender', 'phone', 'phone_code', 'language']);
        $request->validate([
            'name' => 'bail|required',
            'email' => 'bail|nullable|email|unique:users,email,'.$user->id,
            'dob' => 'bail|required',
            'gender' => 'bail|required',
            'phone' => 'bail|required',
        ]);
        if ($request->hasFile('image')) {
            (new CustomController)->deleteFile($user->image);
            $data['image'] = (new CustomController)->imageUpload($request->image);
        }
        $user->update($data);
        $this->changelanguage();

        return redirect()->back()->withStatus(__('patient updated successfully..!!'));
    }

    public function changelanguage()
    {
        App::setLocale(auth()->user()->language);
        session()->put('locale', auth()->user()->language);
        $direction = Language::where('name', auth()->user()->language)->first()->direction;
        session()->put('direction', $direction);

        return true;
    }

    public function selectLanguage($id)
    {
        $language = Language::find($id);
        App::setLocale($language->name);
        session()->put('locale', $language->name);
        $direction = $language->direction;
        session()->put('direction', $direction);
        if (Auth::check()) {
            $user = auth()->user();
            $user->language = $language->name;
            $user->save();
        }

        return redirect()->back();
    }

    public function change_password(Request $request)
    {
        $request->validate([
            'old_password' => 'bail|required|min:6',
            'new_password' => 'bail|required|min:6',
            'confirm_new_password' => 'bail|required|min:6|same:new_password',
        ]);
        $data = $request->all();
        $id = auth()->user();
        if (Hash::check($data['old_password'], $id->password) == true) {
            $id->password = Hash::make($data['new_password']);
            $id->save();

            return redirect()->back()->withStatus(__('Password Changed Successfully.'));
        } else {
            return redirect()->back()->withErrors(['error' => 'old password does not match']);
        }
    }

    public function forgotPassword()
    {
        return view('website.user.forgot_password');
    }

    public function userForgotPassword(Request $request)
    {
        $request->validate(['email' => 'bail|required|email']);
        PasswordResetController::sendLink($request->email);

        return redirect()->back()->with('status', __(PasswordResetController::GENERIC_MESSAGE));
    }

    public function addAddress(Request $request)
    {
        $request->validate([
            'address' => 'required',
        ]);
        $user_address = UserAddress::create($request->only(['address', 'lat', 'lang', 'label']) + ['user_id' => auth()->id()]);

        return response()->json(['success' => true, 'data' => $user_address]);
    }

    public function edit_user_address($address_id)
    {
        $address_id = UserAddress::where('id', $address_id)->where('user_id', auth()->id())->firstOrFail();

        return response(['success' => true, 'data' => $address_id]);
    }

    public function update_user_address(Request $request, $address_id)
    {

        $user_address = UserAddress::where('id', $address_id)->where('user_id', auth()->id())->firstOrFail();
        $user_address->update($request->only(['address', 'lat', 'lang', 'label']));

        return response()->json(['success' => true, 'data' => $user_address]);
    }

    public function delete_user_address($address_id)
    {
        $user_address = UserAddress::where('id', $address_id)->where('user_id', auth()->id())->firstOrFail();
        $user_address->delete();

        return response(['success' => true]);
    }

    public function cancelAppointment(Request $request)
    {
        $appointment = Appointment::where('id', $request->id)->where('user_id', auth()->id())->firstOrFail();
        $data = $request->only(['cancel_reason']);
        $data['cancel_by'] = 'user';
        $data['appointment_status'] = 'cancel';
        $appointment->update($data);
        (new CustomController)->cancelScheduledNotification($appointment->scheduled_notification_id_patient, $appointment->scheduled_notification_id_doctor);

        return response(['success' => true]);
    }

    public function deleteAccount()
    {
        $user = auth()->user();
        if (Appointment::hasUpcomingForPatient($user->id)) {
            return response()->json(['success' => false, 'message' => 'You have upcoming appointments that need to be canceled first!']);
        }
        (new AccountErasureService)->erase($user);
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return response()->json(['success' => true, 'message' => 'Account Delete Successfully!']);
    }
}
