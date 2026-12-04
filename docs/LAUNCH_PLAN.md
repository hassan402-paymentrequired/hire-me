# Proxideck: launch plan

Started 4 December 2026. Tick an item only when its tests pass.

**The constraint:** Paystack rejected the application (to be resubmitted) and PayEngine
compliance waits on documents due in about a month. Until one is approved, the app has to
work with clients paying the provider in person.

## Now

- [x] 1. Only the business owner can withdraw money or change bank details; staff cannot change team roles
- [x] 2. Hold payouts for 24 hours, freeze them while a report is open, let admins refund or pay out
      (also: penalties hit the person reported, not the reporter; the Resolve button sends its form)
- [x] 3. Show only verified providers in search and on the homepage
- [x] 4. One switch for online payments; when off, every booking is "pay in person"
- [x] 5. Pause subscriptions
- [x] 6. Short provider settings, with the rest under "Advanced"
- [x] 7. Comment out the job board routes (keep all the code)
- [x] 8. Remove the "auto release payment" setting that does nothing
- [x] 9. Rename the provider "Wallet" to "Earnings"
- [x] 10. Simple chat on each booking

## Before inviting people

- [ ] Run the new database migrations on the live site
- [ ] Set `FEATURE_ONLINE_PAYMENTS=false` on the live site until a payment company approves the account
- [ ] Click through one booking as a client and as a provider
- [ ] Verify the first providers, because unverified ones no longer show in search

## Waiting on something

- [ ] Deposits on bookings: needs an approved payment company and a decision on the deposit size
- [ ] WhatsApp or SMS alerts: needs a vendor account
- [ ] Admin screen for refunds that need a person to check them: needed once payments are live
- [ ] Real payment, refund and withdrawal test: needs an approved payment company

## Parked for later (code stays)

- Job board
- Booking widget
- PayEngine (kept as is until compliance is done)
- Referrals
