# {!! config('app.name') !!}

> {!! config('app.name') !!} is a booking app for Nigeria. People find trusted local service pros (hair, nails, barbers, makeup, spa, cleaners, plumbers, electricians, technicians and more), see real prices and reviews, pick a free time and book in seconds. {!! $payAtVisit ? 'Clients pay the pro in person at the visit.' : 'Clients can pay safely online; the money is held until the service is done.' !!}

## For people booking a service

- Every business lists its services with prices and durations, its opening hours and real reviews.
- Reviews can only be left by people who completed a booking.
- Pros are ID-verified before they can take bookings; verified businesses show a badge.
- Booking is free for clients. No calls or DMs needed.
- Search all pros: {!! route('explore.index') !!}

## For businesses

- Any service business in Nigeria can list itself, take online bookings 24/7, manage its calendar and team, and collect reviews.
- Each business gets a booking page and a printable QR poster for its shop.
- List a business: {!! route('home') !!} (choose "I'm a pro")

## Key pages

- [Home]({!! route('home') !!})
- [Explore pros]({!! route('explore.index') !!})
- [About]({!! route('about') !!})
- [FAQs]({!! route('faqs') !!})
- [Contact]({!! route('contact') !!})
@if ($categories->isNotEmpty())

## Categories

@foreach ($categories as $category)
- {!! $category !!}
@endforeach
@endif
@if ($businesses->isNotEmpty())

## Businesses on {!! config('app.name') !!}

@foreach ($businesses as $business)
@php($details = collect([\App\Support\Seo::categoryLabel($business->category), collect([$business->city, $business->state])->filter()->unique()->implode(', ')])->filter()->implode(', '))
- [{!! $business->business_name !!}]({!! route('provider.show', $business->slug) !!}){!! $details ? ': '.$details : '' !!}
@endforeach
@endif
