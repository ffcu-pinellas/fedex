<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">














<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en" dir="ltr">
<head>
	<title>FedEx Ground | Return Package Pickup</title>
	<script>
		window.SHF_Config = window.SHF_Config || {};
		window.SHF_Config = {
		analytics: "AnalyticsNone",
		login: "yes",
		alerts:"yes"
		}
	</script><script type="text/javascript"  src="https://www.fedex.com/assets/2f0c4f3a72ae5cd0a0e5f981ba0cc5db9001192124f"></script>
    <style>
    .fdx-sjson-c-footer__nav__list__item__link {
    text-decoration: underline;
    color : #333;
}
.fdx-sjson-c-footer__bottom__list__item__link {
    text-decoration: underline;
    color : white ! important;
    }
    </style>
	<link rel="stylesheet" href="/simplifiedhf/css/common-core_SHF.css"></link>
	<script src="/simplifiedhf/js/script.js"></script>
	<link rel="shortcut icon" type="image/x-icon" href="/images/c/s1/fx-favicon.ico" /> 
	<link rel="stylesheet" href="/css/fedexascend30.css" type="text/css">
	<!--[if lte IE 7]><link rel="stylesheet" type="text/css" href=" /css/t1/ie-min.css" /><![endif]--><!--[if lte IE 6]><link rel="stylesheet" type="text/css" href=" /css/t1/ie6-min.css" /><![endif]--><link rel="stylesheet" href="/css/fedexascend30.css" type="text/css" />
	<script type="text/javascript" language="Javascript1.1"> 

var supported = navigator.userAgent.indexOf("Mozilla")==0 && navigator.userAgent.substring(8,9) >= 3;

      function openWin(HelpFile) {
      if(supported)
        {
         window.open(HelpFile,"howto","resizable=no,scrollbars=yes,status=no,height=500,width=550");
         return false;
        }
      else
         return true;
      }


function openPopupWin (PopupFile, Title, width, height, Left, Top, scrollbar) 
{
	if(supported)
	{
		if (width==null)
			width=395;
	
		if (height==null)
			height=395;
	
		if (Left==null)
			Left= (screen.width-width)/2;
	
		if (Top==null)
			Top= (screen.height-height)/2;

		if (scrollbar==null)
			scrollbar=0

		window.open(PopupFile, Title,"direction=no,menubar=no,location=no,toolbar=no,resizable=no,status=no,scrollbars="+scrollbar+",height="+height+",width="+width+",left="+Left+",ScreenX="+Left+",top="+Top+",ScreenY="+Top);
		return false;
	}
	else
		return true;
}

function showHideID(showHide, val) {
	//showHide = 'show' to show the field or 'hide' to hide the field
	var id 	= document.getElementById(val);
	if (id == null)
		return;
	if (showHide == 'hide')	
		id.style.display = 'none'; 
	else
		id.style.display = ''; 
}  
</script>
	<script language="javascript">

var x = "<style>ul li { margin-left: -24px; }</style>";
var y = "<style>ul { margin-left: -24px; }</style>";
var nncheck = navigator.userAgent.indexOf("Mozilla")==0 && navigator.appName == "Netscape";
if(nncheck) {
		document.writeln(y);
	}
	else {
		document.writeln(x);
	}
</script>

<noscript>
     <style>
          ul li {
               margin-left: -24px;
          }
     </style>
</noscript>


<script type="text/javascript">

function clearPickupTypeRadios() {
	var radList = document.getElementsByName('pickupType');
	for (var i = 0; i < radList.length; i++) {
	   if(radList[i].checked) radList[i].checked = false;
	}
}

function setWeightOver150ToNo() {
	var radList = document.getElementsByName('weightOver150');
    radList[0].checked = false;
    radList[1].checked = true;
}

function ClearFields()
{
   // Clear all fields:
   with (document.rppRequestForm)
   {
      trackingId.value = "";
      companyName.value = "";
      address1.value = "";
      address2.value = "";
      city.value = "";
      state.selectedIndex = 0;
      province.selectedIndex = 0;
      zip.value = "";
      country.selectedIndex = 1;
      contactName.value = "";
      phoneNum.value = "";
      //closingTime.value = hdnTime.value;
      numPackages.value = hdnPackages.value;
      pickupDate.value = hdnDate.value;
      pickupLocation.selectedIndex = 0;
      comments.value = "";
   }
   updateStateList("US");
   clearPickupTypeRadios();
   setWeightOver150ToNo();
}

//Confirmation message to user when scheduling pickup
function ConfirmRequest()
{
	window.alert("Your Return Package Pickup request for" + " " +  document.rppRequestForm.numPackages.value + " " + "package(s) is in progress. Please do not submit another request until you receive confirmation for this one. Confirmation may take a few minutes and will be displayed on the Pickup Confirmation page.");
	return true;
}

function updateStateList(contryname){
	//var selValue = document.getElementById('country').value;
	if(contryname == 'CA'){
		showHideID('hide', 'stateSpacer');
		showHideID('hide', 'stateError');
		showHideID('hide', 'stateField');
		showHideID('show', 'provinceSpacer');
		showHideID('show', 'provinceError');
		showHideID('show', 'provinceField');		
	}else{
		showHideID('show', 'stateSpacer');
		showHideID('show', 'stateError');
		showHideID('show', 'stateField');
		showHideID('hide', 'provinceSpacer');
		showHideID('hide', 'provinceError');
		showHideID('hide', 'provinceField');					
	}
}

</script>
</head>

<body style="
    margin: 0;
    background: #e5e5e5 url(/images/c/t1/global/bg-page.png) repeat-x 0 -30px;
    direction: ltr;
">







<div id="container">
<div id="fedex-header"></div>	

	







<script type="text/javascript">
function changePickupDate(){
	var pickupTypeResidence = document.getElementById('pickupTypeResidence').checked;
	var weightOver150No = document.getElementById('weightOver150No').checked;

    if(weightOver150No==true && pickupTypeResidence==true){
    	document.getElementById('pickupDate').value = '12/12/2026';
    }else{
    	document.getElementById('pickupDate').value = '12/14/2026';
    }
}

</script>


<div id="content" class="fx_clearfix">


<form name="rppRequestForm" action="rppRequest.do" method="post" style="
    background-color: white;">
	<!-- MAIN -->
	<table width='760' border='0' cellpadding='0' cellspacing='0'>
		<tr>
			<td width='15'><img src='/images/shared/spacer.gif' width='15' height='20' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services' /></td>
			<td>
				<table width='745' border='0' cellpadding='0' cellspacing='0'>
					<tr>
						<td align='left' class='mainheader2' colspan='2'>
							Schedule a Ground Return Package Pickup
						</td>
					</tr>
					<tr valign='bottom'>
						<td align='left' class='mainheader1'>
							FedEx Ground Pickup Information
						</td>
						<td align='right'>
							<table border='0' cellpadding='0' cellspacing='0'>
								<tr>
									<td align='right'><a href="QuickHelp.do?page=EntryPage" target="_blank" onclick="return openPopupWin('QuickHelp.do?page=EntryPage', '', 605, 440, 0, 0, 1)"><img src='/images/ascend/shared/icon_quickhelp.gif' border='0' alt=''  onmouseover="window.status=''; return true;" onmouseout="window.status=''; return true;" /><img src='/images/shared/spacer.gif' width='5' height='18' border='0' alt=''/></a></td>
									<td align='right'><a href="QuickHelp.do?page=EntryPage" target="_blank" class="small" onclick="return openPopupWin('QuickHelp.do?page=EntryPage', '', 605, 440, 0, 0, 1)" onmouseover="window.status=''; return true;" onmouseout="window.status=''; return true;">Quick Help</a></td>
								</tr>
							</table>
						</td>
					</tr>
				</table>
				<table width='745' border='0' cellpadding='0' cellspacing='0'>
					<tr>
						<td><img src='/images/shared/spacer.gif' width='15' height='15' border='0' alt=''/></td>
					</tr>
					<tr bgcolor='#660099' valign='middle' >
						<td>
							<table border='0' cellpadding='0' cellspacing='0'>
								<tr>
									<td><img src='/images/shared/spacer.gif' width='5' height='25' border='0' alt=''/></td>
									<td><img src='/images/ascend/shared/steps_1_white.gif' border='0' alt=''/></td>
									<td><img src='/images/shared/spacer.gif' width='2' height='1' border='0' alt=''/><b class='stepson'>Enter information</b></td>
									<td><img src='/images/shared/spacer.gif' width='5' height='25' border='0' alt=''/></td>
									<td><img src='/images/ascend/shared/steps_2_purple.gif' border='0' alt=''/></td>
									<td><img src='/images/shared/spacer.gif' width='2' height='1' border='0' alt=''/><b class='stepsoff'>Pickup confirmation</b></td>
								</tr>
							</table>
						</td>
						<td><img src='/images/shared/spacer.gif' width='5' height='25' border='0' alt=''/></td>
					</tr>
					<tr valign='top' bgcolor='#00CC00'>
						<td colspan='2'><img src='/images/shared/spacer.gif' width='1' height='3' border='0' alt=''/></td>
					</tr>
					<!-- tr height='10' bgcolor='#E6E6E6' -->
					<tr  bgcolor='#E6E6E6'>
						<!--step header information spacing-->
						<td colspan='2'><img src='/images/shared/spacer.gif' width='15' height='10' border='0' alt=''/></td>
					</tr>
				</table>
				<table width='745' border='0' cellpadding='0' cellspacing='0' bgcolor='#E6E6E6'>
					<tr>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
						<td class='error'><img src='/images/shared/spacer.gif' width='1' height='0' border='0' alt=''/></td>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
					</tr>
					<tr>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='' /></td>
						<td align='left' width='735'>
							To schedule a <b>FedEx Ground</b> Return Package Pickup, please complete the information below.
							<br/><br/>Asterisk (*) indicates required fields.
						</td>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
					</tr>
					<tr>
						<td width='5' colspan='3'><img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt=''/></td>
					</tr>
				</table>
				<!-- pickup information A table-->
				<table width='745' border='0' cellpadding='0' cellspacing='0'>
					<tr bgcolor = '#999999'>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='25' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services' /></td>
						<td class='subheaderwhite1' width='360' >
							Pickup information
						</td>
						<td width='15' bgcolor='#E6E6E6'><img src='/images/shared/spacer.gif' width='15' height='1' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services' /></td>
						<td width='5' ><img src='/images/shared/spacer.gif' width='5' height='1' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
						<td class='subheaderwhite1' width='360'>
							Pickup information - continued
						</td>
					</tr>
					<!-- tr height='10' bgcolor='#CCCCCC' -->
					<tr bgcolor='#CCCCCC'>
						<td height='10' width='5'><img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
						<td width='360'>
							<img src='/images/shared/spacer.gif' width='5' height='1' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
						</td>
						<td width='15' bgcolor='#E6E6E6'><img src='/images/shared/spacer.gif' width='5' height='1' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
						<td width='360'><img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
					</tr>
				</table>
				<table width='745' border='0' cellpadding='0' cellspacing='0' bgcolor='#CCCCCC'>
					<tr>
						<td valign='top' align='left'>
							<table width='365' border='0' cellpadding='0' cellspacing='0' nowrap="true">
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5'><img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/></td>
									<td align='right' class='subheaderblack1' width='148'>
										*<a href="QuickHelp.do?page=EntryPage" target="_blank" onclick="return openPopupWin('QuickHelp.do?page=EntryPage', '', 605, 440, 0, 0, 1)" onmouseover="window.status=''; return true;" onmouseout="window.status=''; return true;">Tracking ID from label</a>
									</td>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/>
									</td>
									<td align='left'>
									<input type="text" name="trackingId" maxlength="22" value="" class="nnform">
										
									</td>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/>
									</td>
									<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								    </tr>
								</tr>								    
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*Country
									</td>
									<td></td>
									<td align='left'>
										<select id='country' name='country' class='nnform' onchange="javascript:updateStateList(this.options[this.selectedIndex].value);" >									
											<option value="CA"  >Canada</option>
											<option value="US"  SELECTED>United States</option>
										</select>
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*Contact name
									</td>
									<td></td>
									<td align='left'>
										<input type="text" name="contactName" maxlength="40" value="" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*Company
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="companyName" maxlength="30" value="" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*Address
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="address1" maxlength="30" value="" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td></td>
									<td></td>
									<td align='left'>
									<input type="text" name="address2" maxlength="30" value="" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*City
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="city" maxlength="25" value="" class="nnform">									
									</td>
								</tr>
								<tr id="stateSpacer" valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr id="stateError" valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr id="stateField" valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*State/Province
									</td>
									<td></td>
									<td align='left'>									
										<select class='nnform' id='state' name='state'>
                  				<option value="">&lt;Select&gt;</option>
                  		<option value="AL" >Alabama</option>
						<option value="AK"  >Alaska</option>
						<option value="AZ"  >Arizona</option>
						<option value="AR"  >Arkansas</option>
						<option value="CA"  >California</option>
						<option value="CO"  >Colorado </option>
						<option value="CT"  >Connecticut </option>
						<option value="DE"  >Delaware</option>
						<option value="DC"  >District of Columbia</option>						
						<option value="FL"  >Florida</option>
						<option value="GA"  >Georgia</option>
						<option value="HI"  >Hawaii </option>
						<option value="ID"  >Idaho</option>
						<option value="IN"  >Indiana</option>
						<option value="IL"  >Illinois</option>
						<option value="IA"  >Iowa</option>
						<option value="KS"  >Kansas</option>
						<option value="KY"  >Kentucky</option>
						<option value="LA"  >Louisiana</option>
						<option value="ME"  >Maine</option>
						<option value="MD"  >Maryland</option>
						<option value="MA"  >Massachusetts </option>
						<option value="MI"  >Michigan</option>
						<option value="MN"  >Minnesota</option>				
						<option value="MS"  >Mississippi</option>
						<option value="MO"  >Missouri</option>
						<option value="MT"  >Montana </option>
						<option value="NE"  >Nebraska</option>
						<option value="NV"  >Nevada</option>
						<option value="NH"  >New Hampshire</option>
						<option value="NJ"  >New Jersey</option>
						<option value="NM"  >New Mexico </option>
						<option value="NY"  >New York</option>
						<option value="NC"  >North Carolina</option>
						<option value="ND"  >North Dakota</option>
						<option value="OH"  >Ohio</option>
						<option value="OK"  >Oklahoma</option>
						<option value="OR"  >Oregon</option>
						<option value="PA"  >Pennsylvania</option>
						<option value="RI"  >Rhode Island</option>
						<option value="SC"  >South Carolina</option>
						<option value="SD"  >South Dakota</option>
						<option value="TN"  >Tennessee</option>
						<option value="TX"  >Texas</option>
						<option value="UT"  >Utah</option>
						<option value="VT"  >Vermont</option>
						<option value="VA"  >Virginia</option>
						<option value="WA"  >Washington</option>
						<option value="WV"  >West Virginia</option>
						<option value="WI"  >Wisconsin</option>
						<option value="WY"  >Wyoming</option>
										</select>
									</td>
								</tr>
						<tr id="provinceSpacer" valign="top" style="DISPLAY: none">
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
						</tr>
						<tr id="provinceError" valign="top" style="DISPLAY: none">
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
						</tr>
						<tr id="provinceField" valign="top" style="DISPLAY: none">
					         <td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
							</td>
									<td align='right' class='subheaderblack1'>
										*State/Province
									</td>
									<td></td>
									<td align='left'>									
										<select class='nnform' id='province' name='province'>
                  				<option value="">&lt;Select&gt;</option>
						<option value="AB"  >Alberta</option>
						<option value="BC"  >British Columbia</option>
						<option value="MB"  >Manitoba</option>
						<option value="NB"  >New Brunswick</option>
						<option value="NF"  >Newfoundland and Labrador</option>
						<option value="NS"  >Nova Scotia</option>
						<option value="NT"  >Northwest Territories</option>
						<option value="NV"  >Nunavut</option>
						<option value="ON"  >Ontario</option>
						<option value="PE"  >Prince Edward Island</option>
						<option value="PQ"  >Québec</option>
						<option value="SK"  >Saskatchewan</option>
						<option value="YT"  >Yukon</option>
										</select>
									</td>
						</tr>							
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*ZIP/Postal code
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="zip" maxlength="11" size="12" value="" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1'>
										*Phone number
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="phoneNum" maxlength="18" value="" class="nnform">
										
									</td>
								</tr>								
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='20' border='0' alt=''/></td>
								</tr>
							</table>
						</td>
						<td width='15' bgcolor='#E5E5E5'>
							<img src='/images/shared/spacer.gif' width='15' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
						</td>
						<td valign='top' align='left'>
							<!-- pickup information B table-->
							<table width='365' border='0' cellpadding='0' cellspacing='0' valign='top' nowrap="true">
								<tr valign='top'>
									<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3' width='355'><font class='error'></font><img src='/images/shared/spacer.gif' width='0' height='0' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>*Pickup type</td>
									<td width='5' height='5'><img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/></td>
									<td align='left' width='215'>
									<input type="radio" name="pickupType" id="pickupTypeBusiness" property="pickupType" styleClass="nnform"  value="Business"  onclick="javascript:changePickupDate();"/> Business
								    <input type="radio" name="pickupType" id="pickupTypeResidence" property="pickupType" styleClass="nnform"  value="Residence"   onclick="javascript:changePickupDate();"/> Residence										
									</td>
								</tr>							
								<tr valign='top'>
									<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3' width='355'><font class='error'></font><img src='/images/shared/spacer.gif' width='0' height='0' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>*Pickup date</td>
									<td width='5' height='5'><img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/></td>
									<td align='left' width='215'>
									<input type="text" id="pickupDate" name="pickupDate" property="pickupDate" styleClass="nnform" size="11" maxlength='10' value='12/14/2026' />										
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>
										*<a href="QuickHelp.do?page=Packages" target="_blank" onclick="return openPopupWin('QuickHelp.do?page=Packages', '', 205, 205)" onmouseover="window.status=''; return true;" onmouseout="window.status=''; return true;">Number of packages</a>
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="numPackages" maxlength="3" size="4" value="1" class="nnform">
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>								
								<tr valign='top'>
									<td width='5'><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3' width='355'><font class='error'></font><img src='/images/shared/spacer.gif' width='0' height='0' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>*Does any package exceed 150 lbs or contain a hazardous material?</td>
									<td width='5' height='5'><img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/></td>
									<td align='left' width='215'>
									<input type="radio" name="weightOver150" id="weightOver150Yes" property="weightOver150" styleClass="nnform"  value="Yes"  onclick="javascript:changePickupDate();" /> Yes
								    <input type="radio" name="weightOver150" id="weightOver150No" property="weightOver150" styleClass="nnform"  value="No" checked onClick="javascript:changePickupDate();" /> No										
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>
										Pickup location
									</td>
									<td></td>
									<td align='left'>
 										<select name='pickupLocation' class='nnform'>
											<option value="0">None</option>
											<option value="1" >Front</option>
											<option value="2" >Rear</option>
											<option value="3" >Side</option>
										</select>
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='5' border='0' alt=''/></td>
								</tr>
								<tr valign='top'>
									<td><img src='/images/shared/spacer.gif' width='5' height='0' border='0' alt=''/></td>
									<td colspan='3'><font class='error'></font></td>
								</tr>
								<tr valign='top'>
									<td width='5' height='5'>
										<img src='/images/shared/spacer.gif' width='5' height='10' border='0' alt='FedEx, Federal Express, transportation services, overnight shipping, international shipping, freight forwarding, cargo, same day shipping services'/>
									</td>
									<td align='right' class='subheaderblack1' width='139'>
										Special instructions
									</td>
									<td></td>
									<td align='left'>
									<input type="text" name="comments" maxlength="65" size="27" value="" class="nnform">
									<br/><i>(65 character maximum)</i>
									</td>
								</tr>
								<tr valign='top'>
									<td colspan='4'><img src='/images/shared/spacer.gif' width='1' height='20' border='0' alt=''/></td>
								</tr>
							</table>
						</td>
					</tr>
				</table>

				<table width='745' border='0' cellpadding='0' cellspacing='0' bgcolor='#E6E6E6'>
					<tr>
						<td height='15' width='740'><img src='/images/shared/spacer.gif' width='740' height='15' border='0' alt=''/></td>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='1' border='0' alt=''/></td>
					</tr>
					<tr>
						<td align='right'>
							<script type="text/javascript">document.write('<input type="button" name="clearFeilds" value="Clear fields" onclick="javascript:ClearFields();" class="buttongray">')</script>
							<img src='/images/shared/spacer.gif' width='5' height='5' border='0' alt=''/><input type="submit" name="submitValue" value="Schedule pickup" onclick="return ConfirmRequest();" class="buttonpurple">
						</td>
						<td width='5'><img src='/images/shared/spacer.gif' width='5' height='1' border='0' alt=''/></td>
					</tr>
					<tr>
						<td height='15' colspan='2'><img src='/images/shared/spacer.gif' width='5' height='15' border='0' alt=''/></td>
					</tr>
				</table>
				<table width='745' border='0' cellpadding='0' cellspacing='0'>
					<tr>
						<td align='left'><br />
			                        <b class='subheaderblack1'>Please note:</b><br/>
                  			<div class='small'>
                  				<ul>
								<li>You can schedule a FedEx Ground return pickup on <font style='color: #4D148C '>Monday-Friday</font> for business locations or <font style='color: #4D148C '>Tuesday-Saturday</font> for most residential locations and up to 14 days in advance. </li>
								<li>You must have a Return label issued to you by an authorized FedEx Ground shipper. This page is NOT for FedEx Ground Call Tags or FedEx Ground customer 'call-in' pickups. </li>
								<li>Packages picked up from a residence may have one additional transit day; for faster returns, packages can be dropped off at FedEx staffed locations.</li>
								<li>The pickup window for Business locations is 8am-6pm and most Residences is 8am-8pm. Use the special instructions to request an alternative time frame or other pickup comments. These requests are not guaranteed to be accommodated. (Limit 65 characters including spaces).  </li>
								</ul>
							</div>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
	<input type="hidden" name="hdnTime" value="5:00 pm">
	<input type="hidden" name="hdnPackages" value="1">
	<input type="hidden" name="hdnDate" value="12/14/2026">
</form>
<!--set focus to first feild of page-->
<script type="text/javascript" language="JavaScript">
  var focusControl = document.forms["rppRequestForm"].elements["trackingId"];
	// BDM: if NOT Chrome
	if (navigator.userAgent.toLowerCase().indexOf("chrome") < 0) {  	  	
		focusControl.focus();
	}
	
  var currentCountry = "";
  if (document.getElementById('country')!=null) {
	  currentCountry = document.getElementById('country').value;
  }	
  updateStateList(currentCountry);
</script>


	</div>
	
	




</div>


<script type="text/javascript"  src="/thtunliArzanP0gufvbb-cub/f3D34DuJ5k9fVtOk/AxAqCSofPw/FFEeIhp/yXA0"></script></body>
</html>
