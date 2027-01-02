<?php

namespace App\Controllers;

use App\Services\BookingRequests;
use App\Services\BookingService;
use DomainException;
use Throwable;

final class AppointmentController extends BaseController
{
    public function reserve()
    {
        $id = (int) session('user_id');
        try {
            BookingRequests::allow($id, true);
            $slotId = BookingRequests::slotId($this->request->getPost('slot_id'));
            (new BookingService())->reserve($id, $slotId);

            return redirect()->to('patient/appointments')->withCookies()
                ->with('success', 'Your time is held for 10 minutes. Payment is still pending.');
        } catch (DomainException $e) {
            $message = BookingRequests::message($e->getMessage());
        } catch (Throwable $e) {
            log_message('error', 'Web booking failed with {type}', ['type' => get_class($e)]);
            $message = BookingRequests::message('BOOKING_ERROR');
        }

        $date = $this->request->getPost('date');
        $query = is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) ? '?date=' . $date : '';

        return redirect()->to('patient/doctors' . $query)->withCookies()->with('error', $message);
    }

    public function index()
    {
        $id = (int) session('user_id');
        $role = session('user_role');
        try {
            BookingRequests::allow($id, false);
            $page = BookingRequests::page($this->request->getGet());
            $history = (new BookingService())->history($id, $role, $page);
        } catch (DomainException $e) {
            return $this->response->setStatusCode($e->getCode())->setBody(BookingRequests::message($e->getMessage()));
        }

        return view('schedule/appointments', $history + ['doctor' => $role === 'doctor']);
    }
}
