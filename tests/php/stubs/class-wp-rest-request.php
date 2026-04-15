<?php
/**
 * Minimal WP_REST_Request stub for unit tests.
 */
class WP_REST_Request implements ArrayAccess
{
    protected $params = [];
    protected $json_params = [];
    protected $url_params = [];
    protected $body_params = [];
    protected $file_params = [];
    protected $content_type = null;

    public function __construct($method = 'GET', $route = '')
    {
        $this->params['method'] = $method;
        $this->params['route']  = $route;
    }

    public function get_json_params()
    {
        return $this->json_params;
    }

    public function set_json_params($params)
    {
        $this->json_params = $params;
    }

    public function get_param($key)
    {
        return $this->url_params[$key] ?? $this->json_params[$key] ?? $this->params[$key] ?? null;
    }

    public function set_url_params($params)
    {
        $this->url_params = $params;
    }

    public function set_param($key, $value)
    {
        $this->params[$key] = $value;
    }

    public function get_content_type()
    {
        return $this->content_type;
    }

    public function set_content_type($content_type)
    {
        // Match real WP_REST_Request which returns ['value' => '...'] from get_content_type()
        if (is_string($content_type)) {
            $this->content_type = ['value' => $content_type];
        } else {
            $this->content_type = $content_type;
        }
    }

    public function get_body_params()
    {
        return $this->body_params;
    }

    public function set_body_params($params)
    {
        $this->body_params = $params;
    }

    public function get_file_params()
    {
        return $this->file_params;
    }

    public function set_file_params($params)
    {
        $this->file_params = $params;
    }

    // ArrayAccess
    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->params[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->params[$offset] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        $this->params[$offset] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        unset($this->params[$offset]);
    }
}
