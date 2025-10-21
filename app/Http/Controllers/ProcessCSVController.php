<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

class ProcessCSVController extends Controller
{
    private const TITLES = ['Mr', 'Mrs', 'Ms', 'Miss', 'Dr', 'Prof', 'Mister', 'Professor', 'Doctor'];

    /**
     * Parse homeowner names from CSV data
     */
    public function __invoke(): JsonResponse
    {
        $allPeople = [];

        foreach ($this->getCsvData(storage_path('app/examples.csv')) as $line) {
            if (!$line) {
                continue;
            }

            $parsed = $this->parseLine($line);

            if ($parsed) {
                $allPeople = array_merge($allPeople, $parsed);
            }
        }

        return response()->json(array_values($allPeople));
    }

    /**
     * Parse a single line and extract all people
     */
    private function parseLine(string $line): array
    {
        $line = trim($line);

        // for proper csv import we don't need this, but for our sample data:
        if (blank($line) || Str::lower($line) === 'homeowner') {
            return [];
        }

        // Check if line contains multiple people (and/&)
        if ($this->hasMultiplePeople($line)) {
            return $this->parseMultiplePeople($line);
        }

        // Single person
        $person = $this->parseNameSegment($line);
        return $person ? [$person] : [];
    }

    /**
     * Check if line contains multiple people (we could improve to check for titles etc.)
     */
    private function hasMultiplePeople(string $line): bool
    {
        return Str::contains($line, [' and ', ' & '], true);
    }

    /**
     * Parse line with multiple people (eg. "Mr & Mrs Smith")
     */
    private function parseMultiplePeople(string $line): array
    {
        // Split by 'and' or '&'
        $segments = preg_split('/\s+(?:and|&)\s+/i', $line);
        $segments = collect($segments)->map(fn($s) => trim($s));

        $sharedLastName = null;

        // Check each segment to see if any is title-only (shared surname)
        $hasTitleOnly = $segments->contains(function($segment) {
            // auto cleans blank parts and reindexes so we can check parts later
            $parts = Str::of($segment)->explode(' ')->filter()->values();

            // Title only, or title + initial only
            if ($parts->count() === 1 && $this->isTitle($parts[0])) {
                return true;
            }
            if ($parts->count() === 2 && $this->isTitle($parts[0]) && $this->isInitial($parts[1])) {
                return true;
            }

            return false;
        });

        // If we have title-only segments, extract shared surname from the most complete segment
        if ($hasTitleOnly) {
            $sharedLastName = $this->extractSharedLastName($segments);
        }

        $people = [];
        // parse each segment (person)
        foreach ($segments as $segment) {
            $person = $this->parseNameSegment($segment, $sharedLastName);
            if ($person) {
                $people[] = $person;
            }
        }

        return $people;
    }

    /**
     * Extract shared last name from segments
     */
    private function extractSharedLastName(Collection $segments): ?string
    {
        // Find the segment with the most parts (likely has the full name)
        $longestSegment = $segments->sortByDesc(function($segment) {
            return Str::of($segment)->explode(' ')->filter()->count();
        })->first();

        // Last name should always be the last part
        return Str::of($longestSegment)->explode(' ')->filter()->last();
    }

    /**
     * Parse a name segment into a person array
     */
   private function parseNameSegment(string $segment, ?string $sharedLastName = null): ?array
    {
        $parts = collect(explode(' ', trim($segment)))
            ->filter()
            ->values();

        if ($parts->isEmpty()) {
            return null;
        }

        $person = [
            'title'      => null,
            'initial'    => null,
            'first_name' => null,
            'last_name'  => null,
        ];

        // Extract title
        if ($this->isTitle($parts[0])) {
            $person['title'] = $this->normalizeTitle($parts->shift());
        }

        // Extract initial
        if (isset($parts[0]) && $this->isInitial($parts[0])) {
            $person['initial'] = Str::upper(Str::remove('.', $parts->shift()));
        }

        // Remove shared last name from remaining parts
        if ($sharedLastName) {
            $parts = $parts->reject(fn($p) => Str::lower($p) === Str::lower($sharedLastName))
                        ->values();
        }

        // Assign names
        if ($sharedLastName) {
            // All remaining parts must be first name
            $person['first_name'] = $parts->isNotEmpty() ? $parts->implode(' ') : null;
            $person['last_name'] = $sharedLastName;
        } else {
            if ($parts->isEmpty()) {
                $person['last_name'] = null;
            } elseif ($parts->count() === 1) {
                $person['last_name'] = $parts[0];
            } else {
                $person['last_name'] = $parts->pop();
                $person['first_name'] = $parts->implode(' ');
            }
        }

        return $person;
    }


    /**
     * Check if a string is a title
     */
    private function isTitle(string $word): bool
    {
        $cleanWord = Str::rtrim($word, '.');

        return collect(self::TITLES)
            ->map(fn($title) => Str::lower($title))
            ->contains(Str::lower($cleanWord));
    }

    /**
     * Normalize title format
     */
    private function normalizeTitle(string $title): string
    {
        return Str::title(Str::rtrim($title, '.'));
    }

    /**
     * Check if a string is an initial
     */
    private function isInitial(string $word): bool
    {
        $clean = Str::remove('.', $word);
        return Str::length($clean) === 1;
    }

    /**
     * Generator to read CSV line by line efficiently
     */
    private function getCsvData(string $filePath): \Generator
    {
        if (!file_exists($filePath)) {
            // File does not exist
            abort(404, 'CSV file not found.');
        }

        $file = new \SplFileObject($filePath);
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::SKIP_EMPTY);

        foreach ($file as $row) {
            // Skip false or empty rows
            if ($row === false || $row === [null]) {
                continue;
            }

            // For single-column CSV, yield the trimmed string (yield to avoid loading all into memory)
            yield trim($row[0] ?? '');
        }
    }
}
