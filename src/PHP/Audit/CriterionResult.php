<?php
namespace StatuteSeo\Audit;

/**
 * Immutable value object representing one criterion's evaluation result.
 *
 * Valid statuses: pass, warning, fail, info, na.
 * info and na are excluded from the weighted score.
 *
 * @since 1.0.0 Added as part of audit engine redesign.
 */
final class CriterionResult {

    /**
     * Criterion identifier.
     *
     * @var string
     */
    public readonly string $id;

    /**
     * Section this criterion belongs to.
     *
     * @var string
     */
    public readonly string $section;

    /**
     * Status: pass|warning|fail|info|na.
     *
     * @var string
     */
    public readonly string $status;

    /**
     * Human-readable result message.
     *
     * @var string
     */
    public readonly string $message;

    /**
     * Criterion weight used in score calculation.
     *
     * @var int
     */
    public readonly int $weight;

    /**
     * Build a criterion result.
     *
     * @since 1.0.0
     *
     * @param string $id      Criterion identifier.
     * @param string $section Section name.
     * @param string $status  pass|warning|fail|info|na.
     * @param string $message Human-readable message.
     * @param int    $weight  Weight used in score formula.
     */
    public function __construct( string $id, string $section, string $status, string $message, int $weight ) {
        $this->id      = $id;
        $this->section = $section;
        $this->status  = $status;
        $this->message = $message;
        $this->weight  = $weight;
    }

    /**
     * Serialize to an array suitable for storage in _statute_seo_audit_data.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Serialized result.
     */
    public function to_array(): array {
        return array(
            'id'      => $this->id,
            'label'   => $this->message,
            'status'  => $this->status,
            'message' => $this->message,
            'weight'  => $this->weight,
        );
    }
}
