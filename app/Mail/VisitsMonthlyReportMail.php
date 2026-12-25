<?php

namespace App\Mail;

use App\Services\Visits\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Last month's website visit figures (visits:monthly-report). No personal data. */
class VisitsMonthlyReportMail extends Mailable
{
    use Queueable;

    public array $overview;
    public array $pages;
    public array $channels;
    public array $countries;
    public string $period;
    public string $link;

    public function __construct(Report $report)
    {
        $this->period = $report->period->start->format('F Y');
        $this->overview = $report->overview();
        $this->pages = $report->pages(5)->all();
        $this->channels = $report->channels()->all();
        $this->countries = $report->countries(5)->all();
        $this->link = rtrim(config('app.url'), '/') . '/admin/visits?period=lastmonth';
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), 'Borneo Refugia Adventure'), subject: "Website visits: {$this->period}");
    }

    public function content(): Content
    {
        return new Content(text: 'mail.visits-monthly-report');
    }
}
