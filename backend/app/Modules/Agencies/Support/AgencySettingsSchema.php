<?php

namespace App\Modules\Agencies\Support;

/**
 * Typed schema for the key/value agency_settings table: allowed groups and keys,
 * validation rules and defaults. Anything not declared here cannot be stored.
 *
 * "public" groups are exposed on the agency's public website API.
 */
final class AgencySettingsSchema
{
    private const COLOR = ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{6})$/'];

    private const URL = ['nullable', 'string', 'max:2048', 'url:https,http'];

    /** @return array<string, array{public: bool, fields: array<string, array{rules: array, default: mixed}>}> */
    public static function groups(): array
    {
        return [
            'branding' => ['public' => true, 'fields' => [
                'logo_url' => ['rules' => self::URL, 'default' => null],
                'logo_dark_url' => ['rules' => self::URL, 'default' => null],
                'favicon_url' => ['rules' => self::URL, 'default' => null],
                'primary_color' => ['rules' => self::COLOR, 'default' => '#0F4C81'],
                'secondary_color' => ['rules' => self::COLOR, 'default' => '#0B2540'],
                'accent_color' => ['rules' => self::COLOR, 'default' => '#F2A541'],
                'background_color' => ['rules' => self::COLOR, 'default' => '#FFFFFF'],
                'text_color' => ['rules' => self::COLOR, 'default' => '#0F172A'],
                'font_family' => ['rules' => ['nullable', 'string', 'in:Inter,Poppins,Manrope,Playfair Display,Lora,DM Sans,Nunito,system-ui'], 'default' => 'Inter'],
            ]],
            'website' => ['public' => true, 'fields' => [
                'title' => ['rules' => ['nullable', 'string', 'max:120'], 'default' => null],
                'description' => ['rules' => ['nullable', 'string', 'max:300'], 'default' => null],
                'tagline' => ['rules' => ['nullable', 'string', 'max:160'], 'default' => null],
                'hero_headline' => ['rules' => ['nullable', 'string', 'max:120'], 'default' => 'Explore the World. Discover New Possibilities.'],
                'hero_subheadline' => ['rules' => ['nullable', 'string', 'max:300'], 'default' => 'Your trusted travel partner for unforgettable journeys, seamless bookings, and exceptional travel experiences.'],
                'hero_image_url' => ['rules' => self::URL, 'default' => null],
                'about_summary' => ['rules' => ['nullable', 'string', 'max:2000'], 'default' => null],
                'footer_text' => ['rules' => ['nullable', 'string', 'max:500'], 'default' => null],
                'office_hours' => ['rules' => ['nullable', 'string', 'max:200'], 'default' => null],
                'google_maps_embed_url' => ['rules' => ['nullable', 'string', 'max:2048', 'url:https', 'starts_with:https://www.google.com/maps/embed'], 'default' => null],
            ]],
            'social' => ['public' => true, 'fields' => [
                'facebook' => ['rules' => self::URL, 'default' => null],
                'instagram' => ['rules' => self::URL, 'default' => null],
                'x' => ['rules' => self::URL, 'default' => null],
                'linkedin' => ['rules' => self::URL, 'default' => null],
                'youtube' => ['rules' => self::URL, 'default' => null],
                'tiktok' => ['rules' => self::URL, 'default' => null],
            ]],
            'seo' => ['public' => true, 'fields' => [
                'meta_title' => ['rules' => ['nullable', 'string', 'max:70'], 'default' => null],
                'meta_description' => ['rules' => ['nullable', 'string', 'max:170'], 'default' => null],
                'og_image_url' => ['rules' => self::URL, 'default' => null],
                'allow_indexing' => ['rules' => ['boolean'], 'default' => true],
            ]],
            'localization' => ['public' => true, 'fields' => [
                'supported_currencies' => ['rules' => ['array', 'max:20'], 'default' => []],
                'supported_currencies.*' => ['rules' => ['string', 'size:3', 'alpha'], 'default' => null],
                'supported_languages' => ['rules' => ['array', 'max:20'], 'default' => ['en']],
                // Only languages the platform has translations for (App\Support\Locales).
                'supported_languages.*' => ['rules' => ['string', 'in:en,ha'], 'default' => null],
            ]],
            // Shown to the agency's own customers in the portal and on documents, not on the public site.
            'payments' => ['public' => false, 'fields' => [
                'bank_transfer_instructions' => ['rules' => ['nullable', 'string', 'max:2000'], 'default' => null],
                'invoice_terms' => ['rules' => ['nullable', 'string', 'max:3000'], 'default' => null],
            ]],
            // Internal: gates what the public site may claim (see docs/compliance.md).
            'compliance' => ['public' => false, 'fields' => [
                'business_description_approved' => ['rules' => ['boolean'], 'default' => false],
                'travel_services_authorised' => ['rules' => ['boolean'], 'default' => false],
                'licence_details' => ['rules' => ['nullable', 'string', 'max:1000'], 'default' => null],
                'notes' => ['rules' => ['nullable', 'string', 'max:2000'], 'default' => null],
            ]],
        ];
    }

    /** @return list<string> */
    public static function groupNames(bool $publicOnly = false): array
    {
        return array_keys(array_filter(self::groups(), fn ($g) => ! $publicOnly || $g['public']));
    }

    /** Validation rules for a payload shaped {group: {key: value}}. */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::groups() as $group => $def) {
            $rules[$group] = ['sometimes', 'array:'.implode(',', array_filter(array_keys($def['fields']), fn ($k) => ! str_contains($k, '*')))];
            foreach ($def['fields'] as $key => $field) {
                $rules["$group.$key"] = $field['rules'];
            }
        }

        return $rules;
    }

    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::groups() as $group => $def) {
            foreach ($def['fields'] as $key => $field) {
                if (! str_contains($key, '*')) {
                    $out[$group][$key] = $field['default'];
                }
            }
        }

        return $out;
    }
}
