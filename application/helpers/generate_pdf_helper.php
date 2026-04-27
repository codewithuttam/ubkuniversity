<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Generate_pdf_helper
{
    public $options;
    public $dompdf;
    public function __construct()
    {
        if (file_exists(FCPATH . 'vendor/autoload.php')) {
                require_once FCPATH . 'vendor/autoload.php';
        } elseif (file_exists(APPPATH . '../vendor/autoload.php')) {
            require_once APPPATH . '../vendor/autoload.php';
        } else {
            show_error('Composer autoloader not found. Please run composer install.');
        }
        $this->options =  new \Dompdf\Options();
        $this->options->set('isRemoteEnabled', true);
        $this->options->set('isHtml5ParserEnabled', true);
        $this->options->set('defaultFont', 'DejaVu Sans');
        $this->dompdf = new \Dompdf\Dompdf($this->options);
    }

    public function html_to_pdf($html, $save_path, $file_name = null)
    {
        try {
            if (!class_exists('\Dompdf\Dompdf')) {
                throw new Exception('Dompdf classes not found. Please check composer installation.');
            }

            //$dompdf->setBasePath($url);
            
            $this->dompdf->loadHtml($html);
            $this->dompdf->setPaper('a4', 'portrait');
            //$dompdf->setPaper( array(0,0,822,848), 'portrait' );
            $this->dompdf->render();
            $output = $this->dompdf->output();
            if (!$file_name) {
                $file_name = "UBK-DOC-" . time() . ".pdf";
            }
            $uploadDirectory = FCPATH . $save_path;
            if (!file_exists($uploadDirectory)) {
				mkdir($uploadDirectory, 0777, true);
			}
            $file_path = FCPATH . $save_path . $file_name;
            file_put_contents($file_path, $output);
            // $dompdf->stream();
            return ["file_name" => $file_name, "file_path" => $file_path];
            
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }
	
}
