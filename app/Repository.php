<?php

declare(strict_types=1);

final class AppRepository
{
    public function __construct(private readonly ?PDO $db)
    {
    }

    public function available(): bool
    {
        return $this->db instanceof PDO && $this->dbError() === null;
    }

    public function dbError(): ?string
    {
        return $GLOBALS['app_boot_error'] ?? null;
    }

    public function allTemplates(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        return $this->many('SELECT * FROM templates ORDER BY updated_at DESC LIMIT 24');
    }

    public function allJobs(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        $sql = 'SELECT generation_jobs.*, templates.name AS template_name
                FROM generation_jobs
                LEFT JOIN templates ON templates.id = generation_jobs.template_id
                ORDER BY generation_jobs.updated_at DESC LIMIT 24';
        return $this->many($sql);
    }

    public function allDeliveries(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        $sql = 'SELECT email_deliveries.*, generation_jobs.name AS job_name
                FROM email_deliveries
                LEFT JOIN generation_jobs ON generation_jobs.id = email_deliveries.job_id
                ORDER BY email_deliveries.created_at DESC LIMIT 48';
        return $this->many($sql);
    }

    public function generatedOutputCategories(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        $sql = 'SELECT templates.id AS template_id, templates.name AS template_name, COUNT(*) AS file_count
                FROM generation_outputs
                JOIN generation_jobs ON generation_jobs.id = generation_outputs.job_id
                JOIN templates ON templates.id = generation_jobs.template_id
                WHERE generation_outputs.status = :status
                GROUP BY templates.id, templates.name
                ORDER BY templates.name ASC';
        $statement = $this->db->prepare($sql);
        $statement->execute(['status' => 'generated']);

        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function countGeneratedOutputs(?int $templateId = null, ?string $searchTerm = null): int
    {
        if (!$this->db instanceof PDO) {
            return 0;
        }

        $sql = 'SELECT COUNT(*)
                FROM generation_outputs
                JOIN generation_jobs ON generation_jobs.id = generation_outputs.job_id
                WHERE generation_outputs.status = :status';
        $params = ['status' => 'generated'];

        if ($templateId !== null && $templateId > 0) {
            $sql .= ' AND generation_jobs.template_id = :template_id';
            $params['template_id'] = $templateId;
        }

        $searchTerm = trim((string) $searchTerm);
        if ($searchTerm !== '') {
            $sql .= ' AND generation_outputs.output_filename LIKE :search_term';
            $params['search_term'] = '%' . $searchTerm . '%';
        }

        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    public function allGeneratedOutputs(int $limit = 40, int $offset = 0, ?int $templateId = null, ?string $searchTerm = null): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        $sql = 'SELECT generation_outputs.*, generation_jobs.name AS job_name, generation_jobs.template_id,
                       templates.name AS template_name
                FROM generation_outputs
                JOIN generation_jobs ON generation_jobs.id = generation_outputs.job_id
                JOIN templates ON templates.id = generation_jobs.template_id
                WHERE generation_outputs.status = :status';

        if ($templateId !== null && $templateId > 0) {
            $sql .= ' AND generation_jobs.template_id = :template_id';
        }

        $searchTerm = trim((string) $searchTerm);
        if ($searchTerm !== '') {
            $sql .= ' AND generation_outputs.output_filename LIKE :search_term';
        }

        $sql .= '
                ORDER BY templates.name ASC, generation_outputs.id DESC
                LIMIT :limit OFFSET :offset';

        $statement = $this->db->prepare($sql);
        $statement->bindValue(':status', 'generated');
        if ($templateId !== null && $templateId > 0) {
            $statement->bindValue(':template_id', $templateId, PDO::PARAM_INT);
        }
        if ($searchTerm !== '') {
            $statement->bindValue(':search_term', '%' . $searchTerm . '%');
        }
        $statement->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $statement->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findTemplate(int $id): ?array
    {
        if (!$this->available()) {
            return null;
        }

        $template = $this->one('SELECT * FROM templates WHERE id = :id LIMIT 1', ['id' => $id]);
        if (!$template) {
            return null;
        }

        $decodeLayer = static function (array $layer): array {
            $layer['style'] = json_decode((string) ($layer['style_json'] ?? '{}'), true) ?: [];
            unset($layer['style_json']);
            return $layer;
        };

        $pages = $this->many(
            'SELECT * FROM template_pages WHERE template_id = :template_id ORDER BY page_index ASC, id ASC',
            ['template_id' => $id]
        );

        $layersByPage = [
            'root' => [],
        ];
        $allLayers = $this->many(
            'SELECT * FROM template_layers WHERE template_id = :template_id ORDER BY z_index ASC, id ASC',
            ['template_id' => $id]
        );

        foreach ($allLayers as $layer) {
            $pageRef = !empty($layer['page_id']) ? (int) $layer['page_id'] : 'root';
            $layersByPage[$pageRef][] = $decodeLayer($layer);
        }

        $template['layers'] = $layersByPage['root'] ?? [];

        $pageList = [];
        $pageIdx = 0;
        foreach ($pages as $page) {
            $pageId = (int) $page['id'];
            $page['layers'] = $layersByPage[$pageId] ?? [];
            $page['page_index'] = (int) ($page['page_index'] ?? $pageIdx);
            $pageList[] = $page;
            $pageIdx++;
        }

        if (!$pageList) {
            $pageList[] = [
                'id' => null,
                'template_id' => $id,
                'name' => 'Page 1',
                'page_index' => 0,
                'background_path' => (string) ($template['background_path'] ?? ''),
                'canvas_width' => (int) ($template['canvas_width'] ?? 1200),
                'canvas_height' => (int) ($template['canvas_height'] ?? 675),
                'layers' => $template['layers'],
            ];
            $template['layers'] = [];
        }

        $template['pages'] = $pageList;
        $template['attachments'] = $this->listAttachments($id);

        return $template;
    }

    public function saveTemplate(array $payload): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available. Run the schema setup first.');
        }

        $templateId = isset($payload['id']) ? (int) $payload['id'] : null;
        $this->db->beginTransaction();

        try {
            $categoryId = isset($payload['category_id']) && $payload['category_id'] !== '' && $payload['category_id'] !== null
                ? (int) $payload['category_id']
                : null;
            if ($categoryId !== null && $categoryId <= 0) {
                $categoryId = null;
            }

            if ($templateId) {
                $statement = $this->db->prepare(
                    'UPDATE templates
                     SET name = :name, background_path = :background_path, canvas_width = :canvas_width, canvas_height = :canvas_height,
                         email_subject = :email_subject, email_body_html = :email_body_html, whatsapp_body_text = :whatsapp_body_text,
                         category_id = :category_id
                     WHERE id = :id'
                );
                $statement->execute([
                    'id' => $templateId,
                    'name' => $payload['name'],
                    'background_path' => $payload['background_path'],
                    'canvas_width' => $payload['canvas_width'],
                    'canvas_height' => $payload['canvas_height'],
                    'email_subject' => $payload['email_subject'] ?? '',
                    'email_body_html' => $payload['email_body_html'] ?? '',
                    'whatsapp_body_text' => $payload['whatsapp_body_text'] ?? '',
                    'category_id' => $categoryId,
                ]);

                $this->execute('DELETE FROM template_layers WHERE template_id = :template_id', ['template_id' => $templateId]);
                $this->execute('DELETE FROM template_pages WHERE template_id = :template_id', ['template_id' => $templateId]);
            } else {
                $statement = $this->db->prepare(
                    'INSERT INTO templates (name, background_path, canvas_width, canvas_height, email_subject, email_body_html, whatsapp_body_text, category_id)
                     VALUES (:name, :background_path, :canvas_width, :canvas_height, :email_subject, :email_body_html, :whatsapp_body_text, :category_id)'
                );
                $statement->execute([
                    'name' => $payload['name'],
                    'background_path' => $payload['background_path'],
                    'canvas_width' => $payload['canvas_width'],
                    'canvas_height' => $payload['canvas_height'],
                    'email_subject' => $payload['email_subject'] ?? '',
                    'email_body_html' => $payload['email_body_html'] ?? '',
                    'whatsapp_body_text' => $payload['whatsapp_body_text'] ?? '',
                    'category_id' => $categoryId,
                ]);
                $templateId = (int) $this->db->lastInsertId();
            }

            $insertLayer = $this->db->prepare(
                'INSERT INTO template_layers (
                    template_id, page_id, layer_type, source_mode, label, placeholder_key, pos_x, pos_y, box_width,
                    box_height, rotation_deg, z_index, opacity, is_visible, text_content, image_path, style_json
                 ) VALUES (
                    :template_id, :page_id, :layer_type, :source_mode, :label, :placeholder_key, :pos_x, :pos_y, :box_width,
                    :box_height, :rotation_deg, :z_index, :opacity, :is_visible, :text_content, :image_path, :style_json
                 )'
            );

            $rootLayers = $payload['layers'] ?? [];
            foreach ($rootLayers as $layer) {
                $insertLayer->execute([
                    'template_id' => $templateId,
                    'page_id' => null,
                    'layer_type' => $layer['layer_type'],
                    'source_mode' => $layer['source_mode'],
                    'label' => $layer['label'],
                    'placeholder_key' => $layer['placeholder_key'] ?: null,
                    'pos_x' => $layer['pos_x'],
                    'pos_y' => $layer['pos_y'],
                    'box_width' => $layer['box_width'],
                    'box_height' => $layer['box_height'],
                    'rotation_deg' => $layer['rotation_deg'],
                    'z_index' => $layer['z_index'],
                    'opacity' => $layer['opacity'],
                    'is_visible' => $layer['is_visible'],
                    'text_content' => $layer['text_content'],
                    'image_path' => $layer['image_path'],
                    'style_json' => json_encode($layer['style'], JSON_UNESCAPED_SLASHES),
                ]);
            }

            $pages = is_array($payload['pages'] ?? null) ? array_values($payload['pages']) : [];
            if (!$pages) {
                $pages[] = [
                    'name' => 'Page 1',
                    'page_index' => 0,
                    'background_path' => (string) ($payload['background_path'] ?? ''),
                    'canvas_width' => (int) ($payload['canvas_width'] ?? 1200),
                    'canvas_height' => (int) ($payload['canvas_height'] ?? 675),
                    'layers' => $rootLayers,
                ];
            }

            $insertPage = $this->db->prepare(
                'INSERT INTO template_pages (template_id, name, page_index, background_path, canvas_width, canvas_height)
                 VALUES (:template_id, :name, :page_index, :background_path, :canvas_width, :canvas_height)'
            );

            foreach ($pages as $pageIndex => $page) {
                $pageName = trim((string) ($page['name'] ?? '')) !== '' ? trim((string) $page['name']) : ('Page ' . ($pageIndex + 1));
                $insertPage->execute([
                    'template_id' => $templateId,
                    'name' => $pageName,
                    'page_index' => (int) ($page['page_index'] ?? $pageIndex),
                    'background_path' => (string) ($page['background_path'] ?? ''),
                    'canvas_width' => max(320, (int) ($page['canvas_width'] ?? (int) ($payload['canvas_width'] ?? 1200))),
                    'canvas_height' => max(200, (int) ($page['canvas_height'] ?? (int) ($payload['canvas_height'] ?? 675))),
                ]);
                $pageId = (int) $this->db->lastInsertId();

                $layers = is_array($page['layers'] ?? null) ? $page['layers'] : [];
                foreach ($layers as $layer) {
                    $insertLayer->execute([
                        'template_id' => $templateId,
                        'page_id' => $pageId,
                        'layer_type' => $layer['layer_type'],
                        'source_mode' => $layer['source_mode'],
                        'label' => $layer['label'],
                        'placeholder_key' => $layer['placeholder_key'] ?: null,
                        'pos_x' => $layer['pos_x'],
                        'pos_y' => $layer['pos_y'],
                        'box_width' => $layer['box_width'],
                        'box_height' => $layer['box_height'],
                        'rotation_deg' => $layer['rotation_deg'],
                        'z_index' => $layer['z_index'],
                        'opacity' => $layer['opacity'],
                        'is_visible' => $layer['is_visible'],
                        'text_content' => $layer['text_content'],
                        'image_path' => $layer['image_path'],
                        'style_json' => json_encode($layer['style'], JSON_UNESCAPED_SLASHES),
                    ]);
                }
            }

            $this->db->commit();

            return $this->findTemplate($templateId) ?? [];
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function deleteTemplate(int $id): bool
    {
        if (!$this->available()) {
            return false;
        }

        $template = $this->one('SELECT * FROM templates WHERE id = :id', ['id' => $id]);
        if (!$template) {
            return false;
        }

        $attachments = $this->listAttachments($id);
        $this->db->beginTransaction();
        try {
            $this->execute('DELETE FROM templates WHERE id = :id', ['id' => $id]);
            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }

        foreach ($attachments as $attachment) {
            $relativePath = (string) ($attachment['relative_path'] ?? '');
            if ($relativePath !== '') {
                $full = app_storage_path($relativePath);
                if (is_file($full)) {
                    @unlink($full);
                }
            }
        }

        $attachmentDir = app_storage_path('attachments/' . $id);
        if (is_dir($attachmentDir)) {
            @rmdir($attachmentDir);
        }

        return true;
    }

    public function duplicateTemplate(int $id): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available.');
        }

        $source = $this->findTemplate($id);
        if (!$source) {
            throw new RuntimeException('Template not found.');
        }

        $cloneLayer = static function (array $layer): array {
            return [
                'layer_type' => $layer['layer_type'],
                'source_mode' => $layer['source_mode'],
                'label' => $layer['label'],
                'placeholder_key' => $layer['placeholder_key'] ?? '',
                'pos_x' => (float) ($layer['pos_x'] ?? 0),
                'pos_y' => (float) ($layer['pos_y'] ?? 0),
                'box_width' => $layer['box_width'] !== null ? (float) $layer['box_width'] : null,
                'box_height' => $layer['box_height'] !== null ? (float) $layer['box_height'] : null,
                'rotation_deg' => (float) ($layer['rotation_deg'] ?? 0),
                'z_index' => (int) ($layer['z_index'] ?? 1),
                'opacity' => (float) ($layer['opacity'] ?? 1),
                'is_visible' => !empty($layer['is_visible']) ? 1 : 0,
                'text_content' => $layer['text_content'] ?? '',
                'image_path' => $layer['image_path'] ?? null,
                'style' => is_array($layer['style'] ?? null) ? $layer['style'] : [],
            ];
        };

        $pages = array_map(static function (array $page) use ($cloneLayer): array {
            return [
                'name' => (string) ($page['name'] ?? 'Page'),
                'page_index' => (int) ($page['page_index'] ?? 0),
                'background_path' => (string) ($page['background_path'] ?? ''),
                'canvas_width' => (int) ($page['canvas_width'] ?? 1200),
                'canvas_height' => (int) ($page['canvas_height'] ?? 675),
                'layers' => array_map($cloneLayer, $page['layers'] ?? []),
            ];
        }, $source['pages'] ?? []);

        return $this->saveTemplate([
            'name' => ((string) ($source['name'] ?? 'Template')) . ' (Copy)',
            'background_path' => (string) ($source['background_path'] ?? ''),
            'canvas_width' => (int) ($source['canvas_width'] ?? 1200),
            'canvas_height' => (int) ($source['canvas_height'] ?? 675),
            'email_subject' => (string) ($source['email_subject'] ?? ''),
            'email_body_html' => (string) ($source['email_body_html'] ?? ''),
            'whatsapp_body_text' => (string) ($source['whatsapp_body_text'] ?? ''),
            'layers' => array_map($cloneLayer, $source['layers'] ?? []),
            'pages' => $pages,
        ]);
    }

    public function createCsvUpload(array $file): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available. Run the schema setup first.');
        }

        $rows = app_csv_rows($file['relative_path']);
        $headers = $rows ? array_keys($rows[0]) : [];
        $sampleRows = array_slice($rows, 0, 5);

        $statement = $this->db->prepare(
            'INSERT INTO csv_uploads (original_name, stored_path, row_count, header_json)
             VALUES (:original_name, :stored_path, :row_count, :header_json)'
        );
        $statement->execute([
            'original_name' => $file['original_name'],
            'stored_path' => $file['relative_path'],
            'row_count' => count($rows),
            'header_json' => json_encode($headers, JSON_UNESCAPED_SLASHES),
        ]);

        return [
            'id' => (int) $this->db->lastInsertId(),
            'headers' => $headers,
            'row_count' => count($rows),
            'sample_rows' => $sampleRows,
            'stored_path' => $file['relative_path'],
        ];
    }

    public function findCsvUpload(int $id): ?array
    {
        return $this->one('SELECT * FROM csv_uploads WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    public function createJob(array $payload): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available. Run the schema setup first.');
        }

        $statement = $this->db->prepare(
            'INSERT INTO generation_jobs (template_id, csv_upload_id, name, mapping_json, email_column, whatsapp_column, delivery_mode, status, total_rows)
             VALUES (:template_id, :csv_upload_id, :name, :mapping_json, :email_column, :whatsapp_column, :delivery_mode, :status, :total_rows)'
        );
        $statement->execute([
            'template_id' => $payload['template_id'],
            'csv_upload_id' => $payload['csv_upload_id'] ?: null,
            'name' => $payload['name'],
            'mapping_json' => json_encode($payload['mappings'], JSON_UNESCAPED_SLASHES),
            'email_column' => $payload['email_column'] ?: null,
            'whatsapp_column' => $payload['whatsapp_column'] ?: null,
            'delivery_mode' => $payload['delivery_mode'] ?: 'email',
            'status' => 'ready',
            'total_rows' => $payload['total_rows'],
        ]);

        return $this->findJob((int) $this->db->lastInsertId()) ?? [];
    }

    public function findJob(int $id): ?array
    {
        if (!$this->available()) {
            return null;
        }

        $job = $this->one(
            'SELECT generation_jobs.*, templates.name AS template_name, templates.background_path, templates.canvas_width, templates.canvas_height
             FROM generation_jobs
             JOIN templates ON templates.id = generation_jobs.template_id
             WHERE generation_jobs.id = :id LIMIT 1',
            ['id' => $id]
        );

        if (!$job) {
            return null;
        }

        $job['mappings'] = json_decode((string) $job['mapping_json'], true) ?: [];
        $job['template'] = $this->findTemplate((int) $job['template_id']);
        $job['csv_upload'] = $job['csv_upload_id']
            ? $this->findCsvUpload((int) $job['csv_upload_id'])
            : null;
        $job['outputs'] = $this->many(
            'SELECT * FROM generation_outputs WHERE job_id = :job_id ORDER BY row_index ASC',
            ['job_id' => $id]
        );

        return $job;
    }

    public function replaceOutputs(int $jobId, array $outputs): void
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available.');
        }

        $this->db->beginTransaction();

        try {
            $this->execute('DELETE FROM generation_outputs WHERE job_id = :job_id', ['job_id' => $jobId]);

            $statement = $this->db->prepare(
                'INSERT INTO generation_outputs (job_id, row_index, row_identifier, output_path, output_filename, status, error_message)
                 VALUES (:job_id, :row_index, :row_identifier, :output_path, :output_filename, :status, :error_message)'
            );

            foreach ($outputs as $output) {
                $statement->execute([
                    'job_id' => $jobId,
                    'row_index' => $output['row_index'],
                    'row_identifier' => $output['row_identifier'],
                    'output_path' => $output['output_path'],
                    'output_filename' => $output['output_filename'],
                    'status' => $output['status'],
                    'error_message' => $output['error_message'],
                ]);
            }

            $this->execute(
                'UPDATE generation_jobs SET status = :status, generated_rows = :generated_rows, updated_at = NOW() WHERE id = :id',
                [
                    'id' => $jobId,
                    'status' => 'generated',
                    'generated_rows' => count(array_filter($outputs, fn (array $output): bool => $output['status'] === 'generated')),
                ]
            );

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function saveDelivery(array $payload): void
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available.');
        }

        $statement = $this->db->prepare(
            'INSERT INTO email_deliveries (job_id, output_id, row_index, recipient_email, channel, subject_line, status, error_message, sent_at)
             VALUES (:job_id, :output_id, :row_index, :recipient_email, :channel, :subject_line, :status, :error_message, :sent_at)'
        );
        $statement->execute([
            'job_id' => $payload['job_id'],
            'output_id' => $payload['output_id'],
            'row_index' => $payload['row_index'],
            'recipient_email' => $payload['recipient_email'],
            'channel' => $payload['channel'] ?? 'email',
            'subject_line' => $payload['subject_line'],
            'status' => $payload['status'],
            'error_message' => $payload['error_message'],
            'sent_at' => $payload['sent_at'],
        ]);

        if ($payload['status'] === 'sent') {
            $this->execute(
                'UPDATE generation_jobs SET emailed_rows = emailed_rows + 1, updated_at = NOW() WHERE id = :id',
                ['id' => $payload['job_id']]
            );
        }
    }

    public function listAttachments(int $templateId): array
    {
        if (!$this->available()) {
            return [];
        }
        return $this->many(
            'SELECT * FROM template_attachments WHERE template_id = :template_id ORDER BY created_at ASC, id ASC',
            ['template_id' => $templateId]
        );
    }

    public function addAttachment(int $templateId, array $file): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available.');
        }
        $this->execute(
            'INSERT INTO template_attachments (template_id, original_name, relative_path, mime_type, file_size)
             VALUES (:template_id, :original_name, :relative_path, :mime_type, :file_size)',
            [
                'template_id' => $templateId,
                'original_name' => $file['original_name'],
                'relative_path' => $file['relative_path'],
                'mime_type' => $file['mime_type'],
                'file_size' => $file['size'],
            ]
        );
        $id = (int) $this->db->lastInsertId();
        return $this->one('SELECT * FROM template_attachments WHERE id = :id', ['id' => $id]) ?: [];
    }

    public function findAttachment(int $templateId, int $attachmentId): ?array
    {
        if (!$this->available()) {
            return null;
        }
        return $this->one(
            'SELECT * FROM template_attachments WHERE id = :id AND template_id = :template_id LIMIT 1',
            ['id' => $attachmentId, 'template_id' => $templateId]
        );
    }

    public function removeAttachment(int $templateId, int $attachmentId): bool
    {
        if (!$this->available()) {
            return false;
        }
        $attachment = $this->findAttachment($templateId, $attachmentId);
        if (!$attachment) {
            return false;
        }
        $this->execute(
            'DELETE FROM template_attachments WHERE id = :id AND template_id = :template_id',
            ['id' => $attachmentId, 'template_id' => $templateId]
        );
        $relativePath = (string) ($attachment['relative_path'] ?? '');
        if ($relativePath !== '') {
            $full = app_storage_path($relativePath);
            if (is_file($full)) {
                @unlink($full);
            }
        }
        return true;
    }

    public function allLetterCategories(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }
        return $this->many('SELECT * FROM letter_categories ORDER BY name ASC, id ASC');
    }

    public function activeLetterCategories(): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }
        return $this->many(
            "SELECT * FROM letter_categories WHERE status = 'active' ORDER BY name ASC, id ASC"
        );
    }

    public function findLetterCategory(int $id): ?array
    {
        if (!$this->available()) {
            return null;
        }
        return $this->one('SELECT * FROM letter_categories WHERE id = :id LIMIT 1', ['id' => $id]);
    }

    public function saveLetterCategory(array $payload): array
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available. Run the schema setup first.');
        }
        $id = isset($payload['id']) ? (int) $payload['id'] : null;
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Category name is required.');
        }
        $startingNumber = (int) ($payload['starting_number'] ?? 1);
        if ($startingNumber < 0) {
            $startingNumber = 0;
        }
        $status = in_array(($payload['status'] ?? 'active'), ['active', 'inactive'], true)
            ? (string) $payload['status']
            : 'active';

        if ($id) {
            $currentRow = $this->findLetterCategory($id);
            $currentNumber = $currentRow['current_number'] ?? null;
            if (array_key_exists('current_number', $payload) && $payload['current_number'] !== null && $payload['current_number'] !== '') {
                $parsed = (int) $payload['current_number'];
                if ($parsed >= $startingNumber - 1 || $parsed >= 0) {
                    $currentNumber = $parsed;
                }
            }
            $this->execute(
                'UPDATE letter_categories SET name = :name, starting_number = :starting_number, current_number = :current_number, status = :status WHERE id = :id',
                [
                    'id' => $id,
                    'name' => $name,
                    'starting_number' => $startingNumber,
                    'current_number' => $currentNumber === null ? null : (int) $currentNumber,
                    'status' => $status,
                ]
            );
        } else {
            $this->execute(
                'INSERT INTO letter_categories (name, starting_number, current_number, status) VALUES (:name, :starting_number, NULL, :status)',
                [
                    'name' => $name,
                    'starting_number' => $startingNumber,
                    'status' => $status,
                ]
            );
            $id = (int) $this->db->lastInsertId();
        }
        return $this->findLetterCategory($id) ?? [];
    }

    public function deleteLetterCategory(int $id): bool
    {
        if (!$this->available()) {
            return false;
        }
        $row = $this->findLetterCategory($id);
        if (!$row) {
            return false;
        }
        $this->execute('DELETE FROM letter_categories WHERE id = :id', ['id' => $id]);
        return true;
    }

    public function peekNextSerialNumber(int $categoryId): ?int
    {
        if (!$this->available()) {
            return null;
        }
        $cat = $this->findLetterCategory($categoryId);
        if (!$cat) {
            return null;
        }
        if ($cat['current_number'] === null || $cat['current_number'] === '') {
            return (int) $cat['starting_number'];
        }
        return (int) $cat['current_number'] + 1;
    }

    public function reserveNextSerialNumber(int $categoryId): int
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available for serial reservation.');
        }
        $db = $this->db;
        $inTx = $db->inTransaction();
        if (!$inTx) {
            $db->beginTransaction();
        }
        try {
            $stmt = $db->prepare('SELECT * FROM letter_categories WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $categoryId]);
            $cat = $stmt->fetch();
            if (!$cat) {
                if (!$inTx) {
                    $db->rollBack();
                }
                throw new RuntimeException('Letter category not found for serial reservation.');
            }
            if (($cat['status'] ?? '') !== 'active') {
                if (!$inTx) {
                    $db->rollBack();
                }
                throw new RuntimeException('Letter category is inactive.');
            }
            $starting = (int) ($cat['starting_number'] ?? 1);
            $current = $cat['current_number'] === null || $cat['current_number'] === ''
                ? null
                : (int) $cat['current_number'];

            $next = $current === null ? $starting : ($current + 1);
            if ($next < $starting) {
                $next = $starting;
            }

            $upd = $db->prepare('UPDATE letter_categories SET current_number = :next WHERE id = :id');
            $upd->execute(['id' => $categoryId, 'next' => $next]);

            if (!$inTx) {
                $db->commit();
            }
            return $next;
        } catch (Throwable $e) {
            if (!$inTx && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function templateUsesSerialNumber(array $template): bool
    {
        $layers = $template['layers'] ?? [];
        foreach (($template['pages'] ?? []) as $page) {
            foreach (($page['layers'] ?? []) as $layer) {
                $layers[] = $layer;
            }
        }
        foreach ($layers as $layer) {
            if (($layer['source_mode'] ?? '') === 'serial_number') {
                return true;
            }
        }
        return false;
    }

    public function replaceOutputsWithSerials(int $jobId, array $outputs, ?int $templateCategoryId = null): void
    {
        if (!$this->available()) {
            throw new RuntimeException('Database is not available.');
        }

        $this->db->beginTransaction();
        try {
            $this->execute('DELETE FROM generation_outputs WHERE job_id = :job_id', ['job_id' => $jobId]);

            $statement = $this->db->prepare(
                'INSERT INTO generation_outputs (
                    job_id, row_index, row_identifier, output_path, output_filename, status, error_message,
                    category_id, serial_number
                ) VALUES (
                    :job_id, :row_index, :row_identifier, :output_path, :output_filename, :status, :error_message,
                    :category_id, :serial_number
                )'
            );

            foreach ($outputs as $output) {
                $catId = $templateCategoryId;
                if (isset($output['category_id']) && $output['category_id'] !== null && $output['category_id'] !== '') {
                    $catId = (int) $output['category_id'];
                }
                $serial = null;
                if (isset($output['serial_number']) && $output['serial_number'] !== null && $output['serial_number'] !== '') {
                    $serial = (int) $output['serial_number'];
                }
                $statement->execute([
                    'job_id' => $jobId,
                    'row_index' => $output['row_index'],
                    'row_identifier' => $output['row_identifier'] ?? '',
                    'output_path' => $output['output_path'],
                    'output_filename' => $output['output_filename'],
                    'status' => $output['status'],
                    'error_message' => $output['error_message'] ?? null,
                    'category_id' => $catId,
                    'serial_number' => $serial,
                ]);
            }

            $generated = count(array_filter($outputs, static fn (array $o): bool => ($o['status'] ?? '') === 'generated'));
            $this->execute(
                'UPDATE generation_jobs SET status = :status, generated_rows = :generated_rows, updated_at = NOW() WHERE id = :id',
                [
                    'id' => $jobId,
                    'status' => 'generated',
                    'generated_rows' => $generated,
                ]
            );

            $this->db->commit();
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    private function one(string $sql, array $params = []): ?array
    {
        if (!$this->db instanceof PDO) {
            return null;
        }

        try {
            $statement = $this->db->prepare($sql);
            $statement->execute($params);
            $row = $statement->fetch();

            return $row ?: null;
        } catch (Throwable $exception) {
            $GLOBALS['app_boot_error'] = $exception->getMessage();
            return null;
        }
    }

    private function many(string $sql, array $params = []): array
    {
        if (!$this->db instanceof PDO) {
            return [];
        }

        try {
            $statement = $this->db->prepare($sql);
            $statement->execute($params);
            return $statement->fetchAll() ?: [];
        } catch (Throwable $exception) {
            $GLOBALS['app_boot_error'] = $exception->getMessage();
            return [];
        }
    }

    private function execute(string $sql, array $params = []): void
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
    }
}
