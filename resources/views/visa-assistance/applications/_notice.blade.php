{{-- The file's Notice: the template for where it stands, edited and emailed to the client. $showButton false leaves the button to the page. --}}
@php $visaNotice = \App\Support\VisaNotice::for($application, auth()->user()->name); @endphp
@include('partials._notify-client', [
    'showButton' => $showButton ?? true,
    'noticeFor' => 'visa-'.$application->id,
    'toName' => $application->client_name,
    'email' => $application->client_email,
    'canEmail' => \App\Services\ClientNotifier::canReceive($application->client_email),
    'meta' => $application->reference.' · '.$application->status_label,
    'template' => ['label' => $visaNotice['label'], 'body' => $visaNotice['body']],
    'emptyMessage' => '',
    'subject' => $visaNotice['subject'],
    'action' => route('visa.applications.notify', $application),
    'noEmailText' => 'No client email on the file',
])
