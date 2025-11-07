<?php
$cat_id=$categories[0]['cat_id'];
$username=$this->uri->segment(2);
//print_r($admin_profile);exit;
?>
<!DOCTYPE html>
<html lang="en">
   <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
      <meta name="description" content="">
      <meta name="author" content="">
      <meta name="viewport" content="target-densitydpi=device-dpi, initial-scale=1.0, user-scalable=no" />
      <link rel="icon" type="image/png" href="img/fav.png">
      <title><?php echo $settings[0]['app_name'];?></title>
      <!-- Slick Slider -->
      <link rel="stylesheet" type="text/css" href="<?php echo base_url()?>vendor/slick/slick.min.css"/>
      <link rel="stylesheet" type="text/css" href="<?php echo base_url()?>vendor/slick/slick-theme.min.css"/>
      <!-- Feather Icon-->
      <link href="<?php echo base_url()?>vendor/icons/feather.css" rel="stylesheet" type="text/css">
      <!-- Bootstrap core CSS -->
      <link href="<?php echo base_url()?>vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
      <!-- Custom styles for this template -->
      <link href="<?php echo base_url()?>css/style.css" rel="stylesheet">
      <!-- Sidebar CSS -->
      <link href="<?php echo base_url()?>vendor/sidebar/demo.css" rel="stylesheet">
   </head>
   <body>
      <div class="">
         <div class="text-center mr-top37"><a href="javascript:void(0)">
            <img src="<?php echo base_url();?>uploads/<?php echo $admin_profile[0]['image'];?>" alt="" ></a><br>
           
      </div>
      <!--<div class="">-->
      <!--   <div class="text-center mr-top37"><a href="javascript:void(0)">-->
      <!--      <img src="<?php echo base_url();?>img/PLATE.png" class="hegt60" alt=""></a><br>-->
           
      <!--</div>-->
      <div class="fixed-bottom d-flex align-items-center justify-content-center">
         <a class="btn btn-block d-flex align-items-center btn-lg btn-warning" <?php if($settings[0]['restaurant_status']=='off'){?> data-toggle="modal" data-target="#myModal" <?php }else{?>href="<?php echo base_url('checkout/'.$username) ?>" <?php }?> >
            Book Now <i class="feather-arrow-right ml-auto"></i>
         </a>
      </div>


<div class="container">
  <!-- Modal start here -->
  <div class="modal fade" id="myModal" role="dialog">
    <div class="modal-dialog">
      <!-- Modal content-->
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">We are Close Right Now</h5>
           <button type="button" class="close" data-dismiss="modal">&times;</button> 
        </div>
        <div class="modal-body" id="comotext">
        <?php echo $settings[0]['close_msg'];?>
        </div>
        <div class="modal-footer">
          <!--<button type="button" class="btn btn-default" data-dismiss="modal">Close</button>-->
        </div>
      </div>
      
    </div>
  </div>
 </div>
      <!-- Bootstrap core JavaScript -->
      <script src="<?php echo base_url();?>vendor/jquery/jquery.min.js"></script>
      <script src="<?php echo base_url();?>vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
      <!-- slick Slider JS-->
      <script type="text/javascript" src="<?php echo base_url();?>vendor/slick/slick.min.js"></script>
      <!-- Sidebar JS-->
      <script type="text/javascript" src="<?php echo base_url();?>vendor/sidebar/hc-offcanvas-nav.js"></script>
      <!-- Custom scripts for all pages-->
      <script src="<?php echo base_url();?>js/osahan.js"></script>
   </body>
</html>