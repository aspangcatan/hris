<?php

namespace App\Http\Controllers;

use App\Models\BusinessInterest;
use App\Models\Declarant;
use App\Models\FamilyBackground;
use App\Models\GovernmentRelative;
use App\Models\Liabilities;
use App\Models\Marriages;
use App\Models\PersonalProperties;
use App\Models\RealProperties;
use App\Models\SalnChildren;
use App\Models\Spouse;
use App\Models\SpouseBusinessInterest;
use App\Models\SpouseLiabilities;
use App\Models\SpousePersonalProperties;
use App\Models\SpouseRealProperties;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SalnController extends Controller
{
    /**
     * Child tables of a SALN (saln_declarant.id = <table>.saln_id).
     * Marriages keeps its owner in `userid`, every other table in `user_id`.
     */
    private const CHILD_MODELS = [
        Spouse::class,
        SalnChildren::class,
        Marriages::class,
        RealProperties::class,
        PersonalProperties::class,
        Liabilities::class,
        BusinessInterest::class,
        GovernmentRelative::class,
        SpouseRealProperties::class,
        SpousePersonalProperties::class,
        SpouseLiabilities::class,
        SpouseBusinessInterest::class,
    ];

    /** The logged-in user's SALN header with this id, or null. */
    private function ownSaln($salnId)
    {
        if (empty($salnId)) {
            return null;
        }
        return Declarant::where('id', (int) $salnId)
            ->where('user_id', Auth::id())
            ->first();
    }

    public function getDeclarant(Request $request)
    {
        try {
            $salnId = (int) $request->saln_id;
            $query = DB::table('tdh_user.users as u')
                ->leftJoin('hris.saln_declarant as d', function($join) use ($salnId) {
                    $join->on('u.id', '=', 'd.user_id')
                         ->where('d.id', '=', $salnId);
                })
                ->where('u.id', '=', Auth::id());
            
            $declarant = $query->get(['u.fname', 'u.mname', 'u.lname', 'd.position', 'd.agency',
                    'd.office', 'd.government_id_issued', 'd.government_id_no', 'd.date_issued']);
            return response(['code' => 200, 'results' => $declarant]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function updateDeclarant(Request $request)
    {
        try {
            $declarant = $this->ownSaln($request->saln_id);
            if (!$declarant) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }

            $declarant->position = $request->declarant_position;
            $declarant->agency = $request->declarant_agency;
            $declarant->office = $request->declarant_office;
            $declarant->government_id_issued = $request->declarant_government_id_issued;
            $declarant->government_id_no = $request->declarant_government_id_no;
            $declarant->date_issued = $request->declarant_date_issued;
            $declarant->save();

            return response(['code' => 200, 'message' => 'Declarant Information updated']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function updateSpouse(Request $request)
    {
        try {
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }

            $spouse = Spouse::where('saln_id', $saln->id)->orderByDesc('id')->first();
            $familyBackground = FamilyBackground::where('user_id', Auth::id())->first();

            if (!$spouse) {
                $spouse = new Spouse;
                $spouse->user_id = Auth::id();
                $spouse->saln_id = $saln->id;
            }
            $spouse->compliance_for = $saln->compliance_for;

            if(!$familyBackground){
                $familyBackground = new FamilyBackground;
                $familyBackground->user_id = Auth::id();
            }

            $familyBackground->spouse_fname = $request->spouse_fname;
            $familyBackground->spouse_mname = $request->spouse_mname;
            $familyBackground->spouse_lname = $request->spouse_lname;
            $familyBackground->save();

            $spouse->position = $request->spouse_position;
            $spouse->agency = $request->spouse_agency;
            $spouse->office = $request->spouse_office;
            $spouse->government_id_issued = $request->spouse_government_id_issued;
            $spouse->government_id_no = $request->spouse_government_id_no;
            $spouse->date_issued = $request->spouse_date_issued;
            $spouse->save();
            return response(['code' => 200, 'message' => 'Spouse Information updated']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getDeclarantSpouse(Request $request)
    {
        try {
            $salnId = (int) $request->saln_id;
            $query = DB::table('hris.family_backgrounds as f')
                ->leftJoin('hris.saln_spouse as d', function($join) use ($salnId) {
                    $join->on('f.user_id', '=', 'd.user_id')
                         ->where('d.saln_id', '=', $salnId);
                })
                ->where('f.user_id', '=', Auth::id())
                ->orderByDesc('d.id')
                ->limit(1);

            $declarant = $query->get(['f.spouse_fname', 'f.spouse_mname', 'f.spouse_lname', 'd.position', 'd.agency',
                    'd.office', 'd.government_id_issued', 'd.government_id_no', 'd.date_issued']);
            return response(['code' => 200, 'results' => $declarant]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }


    public function insertSalnChildren(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'birthdate' => 'required|date',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $saln_children = SalnChildren::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$saln_children) {
                $saln_children = new SalnChildren;
                $saln_children->user_id = Auth::id();
            }

            $saln_children->name = $request->name;
            $saln_children->birthdate = $request->birthdate;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $saln_children->saln_id = $saln->id;
            $saln_children->compliance_for = $saln->compliance_for;
            $saln_children->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getChildren(Request $request)
    {
        try {
            $query = SalnChildren::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteSalnChildren(Request $request)
    {
        try {
            $id = $request->id;
            $children = SalnChildren::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $children->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertRealProperties(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'description' => 'required|string',
                'kind' => 'required|string',
                'exact_location' => 'required|string',
                'assessed_value' => 'required|numeric',
                'current_fair' => 'required|numeric',
                'acquisition_year' => 'required|integer|digits:4',
                'acquisition_mode' => 'required|string',
                'acquisition_cost' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $real_properties = RealProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$real_properties) {
                $real_properties = new RealProperties;
                $real_properties->user_id = Auth::id();
            }
            $real_properties->description = $request->description;
            $real_properties->kind = $request->kind;
            $real_properties->exact_location = $request->exact_location;
            $real_properties->assessed_value = $request->assessed_value;
            $real_properties->current_fair = $request->current_fair;
            $real_properties->acquisition_year = $request->acquisition_year;
            $real_properties->acquisition_mode = $request->acquisition_mode;
            $real_properties->acquisition_cost = $request->acquisition_cost;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $real_properties->saln_id = $saln->id;
            $real_properties->compliance_for = $saln->compliance_for;
            $real_properties->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getRealProperties(Request $request)
    {
        try {
            $query = RealProperties::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteRealProperties(Request $request)
    {
        try {
            $id = $request->id;
            $real_properties = RealProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $real_properties->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertPersonalProperties(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'gadget' => 'required|string',
                'various_years' => 'required|string',
                'acquisition_cost' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $personal_properties = PersonalProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$personal_properties) {
                $personal_properties = new PersonalProperties;
                $personal_properties->user_id = Auth::id();
            }

            $personal_properties->gadget = $request->gadget;
            $personal_properties->various_years = $request->various_years;
            $personal_properties->acquisition_cost = $request->acquisition_cost;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $personal_properties->saln_id = $saln->id;
            $personal_properties->compliance_for = $saln->compliance_for;
            $personal_properties->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getPersonalProperties(Request $request)
    {
        try {
            $query = PersonalProperties::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deletePersonalProperties(Request $request)
    {
        try {
            $id = $request->id;
            $personal_properties = PersonalProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $personal_properties->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertLiabilities(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'nature' => 'required|string',
                'creditors_name' => 'required|string',
                'outstanding_balance' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $liabilities = Liabilities::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$liabilities) {
                $liabilities = new Liabilities;
                $liabilities->user_id = Auth::id();
            }

            $liabilities->nature = $request->nature;
            $liabilities->creditors_name = $request->creditors_name;
            $liabilities->outstanding_balance = $request->outstanding_balance;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $liabilities->saln_id = $saln->id;
            $liabilities->compliance_for = $saln->compliance_for;
            $liabilities->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getLiabilities(Request $request)
    {
        try {
            $query = Liabilities::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteLiabilities(Request $request)
    {
        try {
            $id = $request->id;
            $liabilities = Liabilities::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $liabilities->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertBusinessInterest(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'enterprise' => 'required|string',
                'address' => 'required|string',
                'nature' => 'required|string',
                'date_acquisition' => 'required|date',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $business_interest = BusinessInterest::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$business_interest) {
                $business_interest = new BusinessInterest;
                $business_interest->user_id = Auth::id();
            }

            $business_interest->enterprise = $request->enterprise;
            $business_interest->address = $request->address;
            $business_interest->nature = $request->nature;
            $business_interest->date_acquisition = $request->date_acquisition;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $business_interest->saln_id = $saln->id;
            $business_interest->compliance_for = $saln->compliance_for;
            $business_interest->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getBusinessInterest(Request $request)
    {
        try {
            $query = BusinessInterest::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $result = $query->get();
            return response(['code' => 200, 'results' => $result]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteBusinessInterest(Request $request)
    {
        try {
            $id = $request->id;
            $business_interest = BusinessInterest::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $business_interest->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertGovernmentRelative(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string',
                'relationship' => 'required|string',
                'position' => 'required|string',
                'agency' => 'required|string',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $government_relative = GovernmentRelative::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$government_relative) {
                $government_relative = new GovernmentRelative;
                $government_relative->user_id = Auth::id();
            }

            $government_relative->name = $request->name;
            $government_relative->relationship = $request->relationship;
            $government_relative->position = $request->position;
            $government_relative->agency = $request->agency;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $government_relative->saln_id = $saln->id;
            $government_relative->compliance_for = $saln->compliance_for;
            $government_relative->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getGovernmentRelative(Request $request)
    {
        try {
            $query = GovernmentRelative::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $result = $query->get();
            return response(['code' => 200, 'results' => $result]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteGovernmentRelative(Request $request)
    {
        try {
            $id = $request->id;
            $government_relative = GovernmentRelative::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $government_relative->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function insertMarriages(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'spouse' => 'required|string|max:100',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $marriages = Marriages::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('userid', '=', Auth::id());
            })->first();

            if (!$marriages) {
                $marriages = new Marriages;
                $marriages->userid = Auth::id();
            }

            $marriages->spouse = $request->spouse;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $marriages->saln_id = $saln->id;
            $marriages->compliance_for = $saln->compliance_for;
            $marriages->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getMarriages(Request $request)
    {
        try {
            $query = Marriages::where('userid', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $result = $query->get();
            return response(['code' => 200, 'results' => $result]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteMarriage(Request $request)
    {
        try {
            $marriages = Marriages::where('id',$request->id)->first();
            $marriages->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }



    // SPOUSE REAL PROPERTIES
    public function insertSpouseRealProperties(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'description' => 'required|string',
                'kind' => 'required|string',
                'exact_location' => 'required|string',
                'assessed_value' => 'required|numeric',
                'current_fair' => 'required|numeric',
                'acquisition_year' => 'required|integer|digits:4',
                'acquisition_mode' => 'required|string',
                'acquisition_cost' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $real_properties = SpouseRealProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$real_properties) {
                $real_properties = new SpouseRealProperties;
                $real_properties->user_id = Auth::id();
            }

            $real_properties->description = $request->description;
            $real_properties->kind = $request->kind;
            $real_properties->exact_location = $request->exact_location;
            $real_properties->assessed_value = $request->assessed_value;
            $real_properties->current_fair = $request->current_fair;
            $real_properties->acquisition_year = $request->acquisition_year;
            $real_properties->acquisition_mode = $request->acquisition_mode;
            $real_properties->acquisition_cost = $request->acquisition_cost;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $real_properties->saln_id = $saln->id;
            $real_properties->compliance_for = $saln->compliance_for;
            $real_properties->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getSpouseRealProperties(Request $request)
    {
        try {
            $query = SpouseRealProperties::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteSpouseRealProperties(Request $request)
    {
        try {
            $id = $request->id;
            $real_properties = SpouseRealProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $real_properties->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    // SPOUSE PERSONAL PROPERTIES
    public function insertSpousePersonalProperties(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'gadget' => 'required|string',
                'various_years' => 'required|string',
                'acquisition_cost' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $personal_properties = SpousePersonalProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$personal_properties) {
                $personal_properties = new SpousePersonalProperties;
                $personal_properties->user_id = Auth::id();
            }

            $personal_properties->gadget = $request->gadget;
            $personal_properties->various_years = $request->various_years;
            $personal_properties->acquisition_cost = $request->acquisition_cost;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $personal_properties->saln_id = $saln->id;
            $personal_properties->compliance_for = $saln->compliance_for;
            $personal_properties->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    function getSpousePersonalProperties(Request $request)
    {
        try {
            $query = SpousePersonalProperties::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteSpousePersonalProperties(Request $request)
    {
        try {
            $id = $request->id;
            $personal_properties = SpousePersonalProperties::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $personal_properties->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    // SPOUSE LIABILITIES
    public function insertSpouseLiabilities(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'nature' => 'required|string',
                'creditors_name' => 'required|string',
                'outstanding_balance' => 'required|numeric',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $liabilities = SpouseLiabilities::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$liabilities) {
                $liabilities = new SpouseLiabilities;
                $liabilities->user_id = Auth::id();
            }

            $liabilities->nature = $request->nature;
            $liabilities->creditors_name = $request->creditors_name;
            $liabilities->outstanding_balance = $request->outstanding_balance;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $liabilities->saln_id = $saln->id;
            $liabilities->compliance_for = $saln->compliance_for;
            $liabilities->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getSpouseLiabilities(Request $request)
    {
        try {
            $query = SpouseLiabilities::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $results = $query->get();
            return response(['code' => 200, 'results' => $results]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteSpouseLiabilities(Request $request)
    {
        try {
            $id = $request->id;
            $liabilities = SpouseLiabilities::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $liabilities->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    // SPOUSE BUSINESS INTEREST
    public function insertSpouseBusinessInterest(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'enterprise' => 'required|string',
                'address' => 'required|string',
                'nature' => 'required|string',
                'date_acquisition' => 'required|date',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $id = $request->id;
            $business_interest = SpouseBusinessInterest::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();

            if (!$business_interest) {
                $business_interest = new SpouseBusinessInterest;
                $business_interest->user_id = Auth::id();
            }

            $business_interest->enterprise = $request->enterprise;
            $business_interest->address = $request->address;
            $business_interest->nature = $request->nature;
            $business_interest->date_acquisition = $request->date_acquisition;
            $saln = $this->ownSaln($request->saln_id);
            if (!$saln) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }
            $business_interest->saln_id = $saln->id;
            $business_interest->compliance_for = $saln->compliance_for;
            $business_interest->save();
            return response(['code' => 200, 'message' => 'New item added']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function getSpouseBusinessInterest(Request $request)
    {
        try {
            $query = SpouseBusinessInterest::where('user_id', Auth::id());
            $query->where('saln_id', (int) $request->saln_id);
            $result = $query->get();
            return response(['code' => 200, 'results' => $result]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    public function deleteSpouseBusinessInterest(Request $request)
    {
        try {
            $id = $request->id;
            $business_interest = SpouseBusinessInterest::where(function ($query) use ($id) {
                $query->where('id', '=', $id);
                $query->where('user_id', '=', Auth::id());
            })->first();
            $business_interest->forceDelete();
            return response(['code' => 200, 'message' => 'Item deleted']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * Update SALN compliance information (year and filing type)
     */
    public function updateSalnCompliance(Request $request)
    {
        try {
            // saln_declarant.position/agency/office/government_id_issued/
            // government_id_no are NOT NULL with no default - the single
            // "Save & Finalize" button that hits this endpoint always sends
            // all of them together (no partial-update call site exists), so
            // requiring them here is safe and turns a raw SQL crash into a
            // clean, user-facing message instead.
            $validator = Validator::make($request->all(), [
                'saln_id' => 'required|integer',
                'compliance_for' => 'required|date',
                'compliance_type' => 'required|in:Assumption of office,Annual Filing,Exit',
                'filing_type' => 'required|in:Joint Filing,Separate Filing,Not Applicable',
                'declarant_position' => 'required|string',
                'declarant_agency' => 'required|string',
                'declarant_office' => 'required|string',
                'declarant_government_id_issued' => 'required|string',
                'declarant_government_id_no' => 'required|string',
            ]);
            if ($validator->fails()) {
                return response(['code' => 500, 'message' => $validator->errors()->first()]);
            }

            $declarant = $this->ownSaln($request->saln_id);
            if (!$declarant) {
                return response(['code' => 500, 'message' => 'SALN record not found. Close the form and open it again.']);
            }

            $complianceDate = date('Y-m-d', strtotime($request->compliance_for));

            $sameDate = Declarant::where('user_id', Auth::id())
                ->where('compliance_for', $complianceDate)
                ->where('id', '!=', $declarant->id)
                ->exists();
            if ($sameDate) {
                return response(['code' => 500, 'message' => 'You already have another SALN as of '
                    . date('F j, Y', strtotime($complianceDate)) . '. Choose a different date or edit that SALN instead.']);
            }

            $declarant->position = $request->declarant_position;
            $declarant->agency = $request->declarant_agency;
            $declarant->office = $request->declarant_office;
            $declarant->government_id_issued = $request->declarant_government_id_issued;
            $declarant->government_id_no = $request->declarant_government_id_no;
            if ($request->has('declarant_date_issued')) $declarant->date_issued = $request->declarant_date_issued;
            $declarant->compliance_for = $complianceDate;
            $declarant->compliance_type = $request->compliance_type;
            $declarant->filing_type = $request->filing_type;
            $declarant->save();

            // Spouse profile/ID is saved regardless of filing_type - filing_type
            // only decides whether the spouse's assets count in this SALN.
            $spouse = Spouse::where('saln_id', $declarant->id)->orderByDesc('id')->first();
            if (!$spouse) {
                $spouse = new Spouse;
                $spouse->user_id = Auth::id();
                $spouse->saln_id = $declarant->id;
            }
            $spouse->position = $request->spouse_position;
            $spouse->agency = $request->spouse_agency;
            $spouse->office = $request->spouse_office;
            $spouse->government_id_issued = $request->spouse_government_id_issued;
            $spouse->government_id_no = $request->spouse_government_id_no;
            $spouse->date_issued = $request->spouse_date_issued;
            $spouse->compliance_for = $complianceDate;
            $spouse->save();

            // compliance_for on the child rows is informational now (saln_id is
            // the link) - keep it equal to the header's date.
            $this->syncChildDates($declarant);

            // Spouse's name lives in family_backgrounds (shared with the general
            // Employee Profile module, not SALN-specific) - only touch the 3
            // spouse name columns so we never clobber father/mother/other
            // spouse fields (occupation, employer, etc.) already saved there.
            if ($request->has('spouse_fname') || $request->has('spouse_mname') || $request->has('spouse_lname')) {
                $familyBackground = FamilyBackground::where('user_id', Auth::id())->first();
                if (!$familyBackground) {
                    $familyBackground = new FamilyBackground;
                    $familyBackground->user_id = Auth::id();
                }

                $familyBackground->spouse_fname = $request->spouse_fname;
                $familyBackground->spouse_mname = $request->spouse_mname;
                $familyBackground->spouse_lname = $request->spouse_lname;
                $familyBackground->save();
            }

            return response([
                'code' => 200,
                'message' => 'SALN compliance information updated',
                'saln_id' => $declarant->id,
                'net_worth' => $this->calculateNetWorth($declarant),
            ]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /** Set compliance_for on every child row of this SALN to the header's date. */
    private function syncChildDates(Declarant $declarant)
    {
        foreach (self::CHILD_MODELS as $modelClass) {
            DB::table((new $modelClass)->getTable())
                ->where('saln_id', $declarant->id)
                ->update(['compliance_for' => $declarant->compliance_for]);
        }
    }

    /**
     * Column expression for ->sum() on a SALN amount column. Legacy rows store
     * amounts as text with commas ("1,800,000.00"); a plain SUM() stops at the
     * first comma. Strips them the same way the printed SALN does.
     */
    public static function amountSum($column)
    {
        return DB::raw("CAST(REPLACE($column, ',', '') AS DECIMAL(15,2))");
    }

    /** PHP sum of a SALN amount column over fetched rows (same rule as amountSum). */
    private static function sumAmounts(array $rows, $column)
    {
        return array_sum(array_map(function ($v) {
            return (double) str_replace(',', '', (string) $v);
        }, array_column($rows, $column)));
    }

    /**
     * Assets, liabilities and net worth of one SALN (spouse items only count
     * for Joint Filing).
     */
    private function calculateNetWorth(Declarant $declarant)
    {
        $salnId = $declarant->id;

        $declarantAssets = RealProperties::where('saln_id', $salnId)->sum(self::amountSum('acquisition_cost'))
            + PersonalProperties::where('saln_id', $salnId)->sum(self::amountSum('acquisition_cost'));
        $declarantLiabilities = Liabilities::where('saln_id', $salnId)->sum(self::amountSum('outstanding_balance'));

        $spouseAssets = 0;
        $spouseLiabilities = 0;
        if ($declarant->filing_type === 'Joint Filing') {
            $spouseAssets = SpouseRealProperties::where('saln_id', $salnId)->sum(self::amountSum('acquisition_cost'))
                + SpousePersonalProperties::where('saln_id', $salnId)->sum(self::amountSum('acquisition_cost'));
            $spouseLiabilities = SpouseLiabilities::where('saln_id', $salnId)->sum(self::amountSum('outstanding_balance'));
        }

        $totalAssets = $declarantAssets + $spouseAssets;
        $totalLiabilities = $declarantLiabilities + $spouseLiabilities;

        return [
            'declarant_assets' => $declarantAssets,
            'declarant_liabilities' => $declarantLiabilities,
            'spouse_assets' => $spouseAssets,
            'spouse_liabilities' => $spouseLiabilities,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'net_worth' => $totalAssets - $totalLiabilities,
            'spouse_net_worth' => $spouseAssets - $spouseLiabilities
        ];
    }

    /**
     * All SALN records of the authenticated user (one card per saln_declarant row)
     */
    public function getSalnYears()
    {
        try {
            $records = Declarant::where('user_id', Auth::id())
                ->whereNotNull('compliance_for')
                ->orderBy('compliance_for', 'desc')
                ->orderBy('id', 'desc')
                ->get(['id', 'compliance_for', 'compliance_type', 'filing_type', 'created_at']);

            $records->transform(function ($item) {
                $item->year = date('Y', strtotime($item->compliance_for));

                $netWorthData = $this->calculateNetWorth($item);
                $item->total_assets = $netWorthData['total_assets'];
                $item->total_liabilities = $netWorthData['total_liabilities'];
                $item->net_worth = $netWorthData['net_worth'];

                return $item;
            });

            return response(['code' => 200, 'results' => $records]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * One SALN (by saln_id) with all of its items
     */
    public function getSalnByYear(Request $request)
    {
        try {
            $declarant = $this->ownSaln($request->saln_id);
            if (!$declarant) {
                return response(['code' => 404, 'message' => 'SALN record not found']);
            }

            $salnId = $declarant->id;
            $data = ['declarant' => $declarant];
            $keys = [
                'spouse' => Spouse::class,
                'children' => SalnChildren::class,
                'real_properties' => RealProperties::class,
                'personal_properties' => PersonalProperties::class,
                'liabilities' => Liabilities::class,
                'business_interests' => BusinessInterest::class,
                'government_relatives' => GovernmentRelative::class,
                'marriages' => Marriages::class,
                'spouse_real_properties' => SpouseRealProperties::class,
                'spouse_personal_properties' => SpousePersonalProperties::class,
                'spouse_liabilities' => SpouseLiabilities::class,
                'spouse_business_interests' => SpouseBusinessInterest::class,
            ];
            foreach ($keys as $key => $modelClass) {
                $query = $modelClass::where('saln_id', $salnId);
                $data[$key] = $key === 'spouse' ? $query->orderByDesc('id')->first() : $query->get();
            }

            return response(['code' => 200, 'results' => $data]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * Generate SALN Report PDF for one SALN (saln_id)
     */
    public function generateYearlySalnReport(Request $request)
    {
        try {
            $declarant = $this->ownSaln($request->saln_id);
            if (!$declarant) {
                return response(['code' => 404, 'message' => 'SALN record not found']);
            }

            $salnData = $this->getSalnDataForReport($declarant);
            $complianceYear = date('Y', strtotime($declarant->compliance_for));

            // Generate PDF using the existing blade template
            $pdf = \PDF::loadView('pdf.saln', $salnData);

            return $pdf->download('SALN_' . $complianceYear . '_' . Auth::user()->fname . '_' . Auth::user()->lname . '.pdf');
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * Get formatted SALN data for report generation
     */
    private function getSalnDataForReport(Declarant $declarantData)
    {
        $salnId = $declarantData->id;
        $user = Auth::user();
        $spouseData = Spouse::where('saln_id', $salnId)->orderByDesc('id')->first();

        $familyBg = FamilyBackground::where('user_id', Auth::id())->first();

        // Gather all related data
        $children = SalnChildren::where('saln_id', $salnId)
            ->get()
            ->map(function($child) {
                return [
                    'name' => $child->name,
                    'birthdate' => $child->birthdate,
                    'age' => \Carbon\Carbon::parse($child->birthdate)->age
                ];
            });

        $realProperties = RealProperties::where('saln_id', $salnId)->get()->toArray();
        $personalProperties = PersonalProperties::where('saln_id', $salnId)->get()->toArray();
        $liabilities = Liabilities::where('saln_id', $salnId)->get()->toArray();
        $businessInterests = BusinessInterest::where('saln_id', $salnId)->get()->toArray();
        $governmentRelatives = GovernmentRelative::where('saln_id', $salnId)->get()->toArray();

        // Calculate totals
        $realPropertiesSubtotal = self::sumAmounts($realProperties, 'acquisition_cost');
        $personalPropertiesSubtotal = self::sumAmounts($personalProperties, 'acquisition_cost');
        $liabilitiesTotal = self::sumAmounts($liabilities, 'outstanding_balance');

        // If joint filing, include spouse assets
        if ($declarantData->filing_type === 'Joint Filing') {
            $spouseRealProperties = SpouseRealProperties::where('saln_id', $salnId)->get()->toArray();
            $spousePersonalProperties = SpousePersonalProperties::where('saln_id', $salnId)->get()->toArray();
            $spouseLiabilities = SpouseLiabilities::where('saln_id', $salnId)->get()->toArray();

            $realPropertiesSubtotal += self::sumAmounts($spouseRealProperties, 'acquisition_cost');
            $personalPropertiesSubtotal += self::sumAmounts($spousePersonalProperties, 'acquisition_cost');
            $liabilitiesTotal += self::sumAmounts($spouseLiabilities, 'outstanding_balance');
        }

        return [
            'declarant' => (object)[
                'fname' => $user->fname,
                'mname' => $user->mname,
                'lname' => $user->lname,
                'suffix' => $user->suffix ?? null,
                'position' => $declarantData->position,
                'agency' => $declarantData->agency,
                'office' => $declarantData->office,
                'government_id_issued' => $declarantData->government_id_issued,
                'government_id_no' => $declarantData->government_id_no,
                'date_issued' => $declarantData->date_issued,
            ],
            'spouse' => $spouseData ? (object)[
                'spouse_fname' => $familyBg->spouse_fname ?? 'N/A',
                'spouse_mname' => $familyBg->spouse_mname ?? 'N/A',
                'spouse_lname' => $familyBg->spouse_lname ?? 'N/A',
                'position' => $spouseData->position,
                'agency' => $spouseData->agency,
                'office' => $spouseData->office,
                'government_id_issued' => $spouseData->government_id_issued,
                'government_id_no' => $spouseData->government_id_no,
                'date_issued' => $spouseData->date_issued,
            ] : null,
            'address' => $user->address ?? 'N/A',
            'filing_type' => $declarantData->filing_type,
            'compliance_type' => $declarantData->compliance_type,
            'compliance_for' => $declarantData->compliance_for,
            'as_of_year' => date('Y', strtotime($declarantData->compliance_for)),
            'as_of_month' => date('F', strtotime($declarantData->compliance_for)),
            'as_of_day' => date('j', strtotime($declarantData->compliance_for)),
            'children' => $children,
            'real_properties' => $realProperties,
            'personal_properties' => $personalProperties,
            'personal_properties_extended' => [],
            'liabilities' => $liabilities,
            'business' => $businessInterests,
            'relatives' => $governmentRelatives,
            'real_properties_subtotal' => $realPropertiesSubtotal,
            'personal_properties_subtotal' => $personalPropertiesSubtotal,
            'personal_properties_extended_subtotal' => 0,
            'liabilities_total' => $liabilitiesTotal,
            'business_interest' => count($businessInterests) > 0 ? '0' : '1',
            'government_relatives' => count($governmentRelatives) > 0 ? '0' : '1',
            'spouse_signature' => $declarantData->filing_type === 'Joint Filing' ? 1 : 0,
            'print_date' => now(),
            'before_me' => '',
            'day_of' => '',
        ];
    }

    /**
     * Delete one SALN (saln_id) and every row linked to it
     */
    public function deleteSalnRecord(Request $request)
    {
        try {
            $declarant = $this->ownSaln($request->saln_id);
            if (!$declarant) {
                return response(['code' => 404, 'message' => 'SALN record not found.']);
            }

            // All SALN tables are MyISAM today (no real rollback); the
            // transaction keeps this correct once they move to InnoDB.
            DB::transaction(function () use ($declarant) {
                foreach (self::CHILD_MODELS as $modelClass) {
                    DB::table((new $modelClass)->getTable())
                        ->where('saln_id', $declarant->id)
                        ->delete();
                }
                $declarant->delete();
            });

            return response(['code' => 200, 'message' => 'SALN record and all related data deleted successfully.']);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * Start a new SALN: creates its saln_declarant row (the id every item is
     * saved under) and copies the items of the user's latest earlier SALN.
     */
    public function cloneLatestSalnData(Request $request)
    {
        try {
            $request->validate([
                'target_date' => 'required|date'
            ]);

            $targetDate = date('Y-m-d', strtotime($request->target_date));
            $userId = Auth::id();

            // Latest SALN before the target date to copy from
            $latest = Declarant::where('user_id', $userId)
                ->where('compliance_for', '<', $targetDate)
                ->orderBy('compliance_for', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            $declarant = DB::transaction(function () use ($latest, $targetDate, $userId) {
                $declarant = new Declarant;
                $declarant->user_id = $userId;
                $declarant->compliance_for = $targetDate;
                // NOT NULL columns - the real values are sent on Save & Finalize
                $declarant->position = $latest->position ?? '';
                $declarant->agency = $latest->agency ?? '';
                $declarant->office = $latest->office ?? '';
                $declarant->government_id_issued = $latest->government_id_issued ?? '';
                $declarant->government_id_no = $latest->government_id_no ?? '';
                $declarant->date_issued = $latest->date_issued ?? null;
                $declarant->filing_type = $latest->filing_type ?? 'Not Applicable';
                $declarant->save();

                if ($latest) {
                    foreach (self::CHILD_MODELS as $modelClass) {
                        if ($modelClass === Spouse::class) {
                            continue; // spouse profile is pre-filled in the form, saved on finalize
                        }
                        foreach ($modelClass::where('saln_id', $latest->id)->get() as $record) {
                            $newRecord = $record->replicate();
                            $newRecord->saln_id = $declarant->id;
                            $newRecord->compliance_for = $targetDate;
                            $newRecord->save();
                        }
                    }
                }

                return $declarant;
            });

            return response([
                'code' => 200,
                'saln_id' => $declarant->id,
                'cloned_from' => $latest ? $latest->compliance_for : null,
                'message' => $latest
                    ? 'SALN data pre-filled from ' . date('M d, Y', strtotime($latest->compliance_for))
                    : 'New SALN started',
                'declarant' => $latest,
                'spouse' => $latest ? Spouse::where('saln_id', $latest->id)->orderByDesc('id')->first() : null,
                'family_background' => FamilyBackground::where('user_id', $userId)->first(),
            ]);
        } catch (\Exception $exception) {
            return response(['code' => 500, 'message' => $exception->getMessage()]);
        }
    }
}
