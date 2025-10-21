## About

This took longer than I anticipated; what I initially wrote in 30 minutes became a couple of hours (simply due to the inconsistencies with name formatting) - I'd typically extract this into a service with the size it got to, and also depending on use-case, it would probably be best to process in chunks and dispatch jobs to process/store data.

I'd also just use a popular name, parsing library/package vs. writing from scratch, which would have significantly sped up development time.

This should be able to process huge CSV files without a problem, and probably could be better.

It currently just processes the CSV from storage/app.

Could have probably made better use of some Laravel ways such as whereContains etc on collections.
